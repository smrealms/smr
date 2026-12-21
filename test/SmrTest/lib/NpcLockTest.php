<?php declare(strict_types=1);

namespace SmrTest\lib;

use Doctrine\DBAL\Connection;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Smr\Container\DiContainer;
use Smr\Database;
use Smr\NpcLock;

#[CoversClass(NpcLock::class)]
class NpcLockTest extends TestCase {

	#[Override]
	protected function setUp(): void {
		DiContainer::initialize(false);
	}

	#[Override]
	protected function tearDown(): void {
		Database::resetInstance();
		DiContainer::initialize(false);
	}

	public function test_withLock_is_exclusive_per_player_and_releases_after_callback(): void {
		$conn1 = DiContainer::getClass(Connection::class);
		$conn2 = DiContainer::makeClass(Connection::class);

		try {
			$playerID = 1;
			$otherPlayerID = 2;
			// Acquire a lock under the conn1 Connection
			$acquired = NpcLock::withLock(
				$playerID,
				static function() use ($conn2, $playerID, $otherPlayerID) {
					// Make Database::getInstance use the conn2 Connection to simulate
					// a simultaneous page request.
					DiContainer::getContainer()->set(Connection::class, $conn2);
					DiContainer::getContainer()->reset(Database::class);

					// Player 1 is still locked even under the new Connection.
					self::assertTrue(NpcLock::isLocked($playerID));
					$acquiredSamePlayer = NpcLock::withLock(
						$playerID,
						static fn() => self::fail('A busy lock must skip the callback.'),
					);
					self::assertFalse($acquiredSamePlayer);

					// Player 2 is able to acquire a separate lock.
					$acquiredOtherPlayer = NpcLock::withLock(
						$otherPlayerID,
						static function() {},
					);
					self::assertTrue($acquiredOtherPlayer);
					self::assertFalse(NpcLock::isLocked($otherPlayerID));
				},
			);
			self::assertTrue($acquired);
			self::assertFalse(NpcLock::isLocked($playerID));
		} finally {
			$conn1->close();
			$conn2->close();
		}
	}

	public function test_withLock_releases_after_exception(): void {
		$playerID = 1;
		$failure = new RuntimeException('Callback failed');
		$this->expectExceptionObject($failure);

		try {
			NpcLock::withLock($playerID, static fn() => throw $failure);
		} finally {
			self::assertFalse(NpcLock::isLocked($playerID));
		}
	}

}
