<?php declare(strict_types=1);

namespace SmrTest\lib;

use Doctrine\DBAL\Connection;
use Exception;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Smr\Container\DiContainer;
use Smr\Database;
use Smr\Epoch;
use Smr\Exceptions\SectorLockTimeout;
use Smr\Exceptions\UserError;
use Smr\SectorLock;
use SmrTest\BaseIntegrationSpec;

#[CoversClass(SectorLock::class)]
class SectorLockTest extends BaseIntegrationSpec {

	#[Override]
	protected function tearDown(): void {
		// Reset the DI container to avoid contaminating other tests
		DiContainer::initialize(false);
	}

	public function test_getInstance_always_returns_same_instance(): void {
		// Given a SectorLock object
		$original = SectorLock::getInstance();
		// When calling getInstance again
		$second = SectorLock::getInstance();
		self::assertSame($original, $second);
	}

	/**
	 * Test that the `resetInstance` function works properly when NPC_SCRIPT is set.
	 */
	public function test_resetInstance_cli(): void {
		// Set the NPC_SCRIPT variable as if this were a CLI program
		DiContainer::getContainer()->set('NPC_SCRIPT', true);

		// Given a SectorLock object
		$original = SectorLock::getInstance();
		// When calling resetInstance
		SectorLock::resetInstance();
		// Expect a new instance when calling getInstance again
		$second = SectorLock::getInstance();
		self::assertNotSame($original, $second);
	}

	/**
	 * resetInstance should throw if NPC_SCRIPT is false (its default value).
	 */
	public function test_resetInstance(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Only call this function from CLI programs!');
		SectorLock::resetInstance();
	}

	public function test_acquire_same_lock_twice(): void {
		$lock = SectorLock::getInstance();
		// Given that we acquire a lock in sector 1
		self::assertTrue($lock->acquire(1, 1, 1));
		// We can call acquire again for sector 1 without throwing
		self::assertFalse($lock->acquire(1, 1, 1));
	}

	public function test_acquire_two_locks_in_the_same_request_throws(): void {
		$lock = SectorLock::getInstance();
		// Given that we acquire a lock in sector 1
		$lock->acquire(1, 1, 1);
		// We throw if we acquire a lock in sector 2 without first releasing
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('This instance has an active lock in a different sector!');
		$lock->acquire(1, 1, 2);
	}

	public function test_acquire_two_locks_in_different_requests_throws(): void {
		// Whereas two different locks in the same request likely indicates
		// a coding error, two different locks in different request likely
		// indicates malicious use (or perhaps spam clicking?).
		$lock1 = SectorLock::getInstance();
		// Given that we acquire a lock
		$lock1->acquire(1, 1, 1);
		// And we use a new SectorLock instance to simulate a separate request
		$lock2 = DiContainer::makeClass(SectorLock::class);
		// Then if that instance tries to acquire a lock (even for the same
		// sector) before the other instance releases, we throw a UserError.
		$this->expectException(UserError::class);
		$this->expectExceptionMessageIs('Multiple actions cannot be performed at the same time!');
		try {
			$lock2->acquire(1, 1, 1);
		} catch (UserError $e) {
			// Incidentally check that we have set the failed bit correctly
			self::assertTrue($lock2->hasFailed());
			self::assertFalse($lock1->hasFailed());
			throw $e;
		}
	}

	public function test_acquire_timeout_marks_lock_as_failed_and_releases_it(): void {
		$epoch = $this->createStub(Epoch::class);
		// Set the epoch six seconds behind real time so the 5s retry duration
		// has already elapsed on the first loop iteration.
		$epoch->method('getTime')->willReturn(time() - 6);
		DiContainer::getContainer()->set(Epoch::class, $epoch);

		$lock = SectorLock::getInstance();
		$this->expectException(SectorLockTimeout::class);
		$this->expectExceptionMessageIs(
			'Sector lock acquisition timed out for player 2 in sector 3 after 0 checks with unknown locks ahead in the queue.',
		);
		try {
			$lock->acquire(1, 2, 3);
		} catch (SectorLockTimeout $exception) {
			self::assertTrue($lock->hasFailed());
			self::assertFalse($lock->isActive());
			throw $exception;
		}
	}

	public function test_acquire_after_release(): void {
		$lock = SectorLock::getInstance();
		// Given that we acquire a lock in sector 1
		$lock->acquire(1, 1, 1);
		// Then release
		$lock->release();
		// Expect that we can acquire a lock in sector 2 without throwing
		self::assertTrue($lock->acquire(1, 1, 2));
	}

	public function test_release_same_lock_twice(): void {
		$lock = SectorLock::getInstance();
		// Given that we acquire a lock in sector 1
		$lock->acquire(1, 1, 1);
		// Expect that we can call release
		self::assertTrue($lock->release());
		// Expect that we can call release again without throwing
		self::assertFalse($lock->release());
	}

	public function test_release_allows_concurrent_queue_insert(): void {
		// Releasing the only queue entry also runs stale-lock cleanup on the empty queue.
		// The old DELETE by timestamp could lock the gap where the next entry would go.
		$lock = SectorLock::getInstance();
		$lock->acquire(1, 1, 1);
		$lock->release();

		// BaseIntegrationSpec keeps the first connection's transaction open after release(),
		// so a second connection can test for that gap lock without racing the cleanup.
		$other = DiContainer::makeClass(Connection::class);
		// Fail quickly if the insert blocks. A successful insert returns immediately.
		$other->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
		$other->beginTransaction();
		try {
			// Another player should be able to join the queue for a different sector.
			self::assertSame(1, $other->insert('locks_queue', [
				'game_id' => 1,
				'player_id' => 2,
				'sector_id' => 2,
				'timestamp' => Epoch::time(),
			]));
		} finally {
			$other->rollBack();
			$other->close();
		}
	}

	public function test_release_cleans_up_only_expired_entries_and_own_lock(): void {
		$db = Database::getInstance();
		$other = ['game_id' => 1, 'player_id' => 2, 'sector_id' => 2];
		$expiredID = $db->insertAutoIncrement('locks_queue', [...$other, 'timestamp' => 0]);
		$freshID = $db->insertAutoIncrement('locks_queue', [...$other, 'timestamp' => Epoch::time()]);

		$lock = SectorLock::getInstance();
		$lock->acquire(1, 1, 1);
		$lock->release();

		self::assertFalse($db->select('locks_queue', ['lock_id' => $expiredID])->hasRecord());
		self::assertTrue($db->select('locks_queue', ['lock_id' => $freshID])->hasRecord());
		self::assertFalse($db->select('locks_queue', ['game_id' => 1, 'player_id' => 1])->hasRecord());
	}

	public function test_isActive(): void {
		$lock = SectorLock::getInstance();
		// Returns false on a fresh instance
		self::assertFalse($lock->isActive());
		// Returns true after acquire
		$lock->acquire(1, 1, 1);
		self::assertTrue($lock->isActive());
		// Returns false after releasing
		$lock->release();
		self::assertFalse($lock->isActive());
	}

	public function test_getSectorID(): void {
		$lock = SectorLock::getInstance();
		$lock->acquire(1, 2, 3);
		self::assertSame($lock->getSectorID(), 3);
	}

	public function test_getSectorID_before_acquire(): void {
		$lock = SectorLock::getInstance();
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Must acquire lock before calling this method!');
		$lock->getSectorID();
	}

}
