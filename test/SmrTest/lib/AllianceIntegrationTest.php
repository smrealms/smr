<?php declare(strict_types=1);

namespace SmrTest\lib;

use Exception;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Smr\Alliance;
use Smr\Exceptions\AllianceNotFound;
use Smr\Exceptions\UserError;
use SmrTest\BaseIntegrationSpec;

#[CoversClass(Alliance::class)]
class AllianceIntegrationTest extends BaseIntegrationSpec {

	#[Override]
	protected function setUp(): void {
		// Start each test with an empty alliance cache
		Alliance::clearCache();
	}

	public function test_getAlliance_throws_when_no_record_found(): void {
		$this->expectException(AllianceNotFound::class);
		$this->expectExceptionMessageIs('Invalid allianceID: 2 OR gameID: 3');
		Alliance::getAlliance(2, 3);
	}

	public function test_getAllianceByIrcChannel(): void {
		// Create an Alliance and set its IRC channel
		$gameID = 1;
		$channel = '#ircrules';
		$alliance1 = Alliance::createAlliance($gameID, 'test');
		$alliance1->setIrcChannel($channel);
		$alliance1->update();

		// Test that we recover the original Alliance from the IRC channel
		$alliance2 = Alliance::getAllianceByIrcChannel($channel);
		self::assertSame($alliance2, $alliance1);

		// Test that we raise an exception with the wrong IRC channel
		$this->expectException(AllianceNotFound::class);
		$this->expectExceptionMessageIs('Alliance IRC Channel not found');
		Alliance::getAllianceByIrcChannel('#notircrules');
	}

	public function test_getAllianceByName(): void {
		// Create an Alliance with a specific name
		$gameID = 3;
		$name = 'test';
		$alliance1 = Alliance::createAlliance($gameID, $name);

		// Test that we recover the original Alliance from the name
		$alliance2 = Alliance::getAllianceByName($name, $gameID);
		self::assertSame($alliance2, $alliance1);

		// Test that we raise an exception with the wrong Alliance name
		$this->expectException(AllianceNotFound::class);
		$this->expectExceptionMessageIs('Alliance name not found');
		Alliance::getAllianceByName('not' . $name, $gameID);
	}

	public function test_createAlliance(): void {
		// Test arbitrary input
		$gameID = 42;
		$name = 'test';

		$alliance = Alliance::createAlliance($gameID, $name);

		self::assertSame($gameID, $alliance->getGameID());
		self::assertSame($name, $alliance->getAllianceName());
		self::assertSame(1, $alliance->getAllianceID());
	}

	public function test_createAlliance_duplicate_name(): void {
		$name = 'test';
		Alliance::createAlliance(1, $name);
		$this->expectException(UserError::class);
		$this->expectExceptionMessageIs('That alliance name already exists.');
		Alliance::createAlliance(1, $name);
	}

	#[TestWith([NHA_ALLIANCE_NAME])]
	#[TestWith([NPC_FOR_HIRE_ALLIANCE_NAME])]
	public function test_createAlliance_with_reserved_name(string $name): void {
		$this->expectException(UserError::class);
		$this->expectExceptionMessageIs('That alliance name is reserved.');
		Alliance::createAlliance(1, $name);
	}

	public function test_createAlliance_increment_allianceID(): void {
		Alliance::createAlliance(1, 'test1');
		$alliance = Alliance::createAlliance(1, 'test2');
		self::assertSame(2, $alliance->getAllianceID());
	}

	public function test_isNHA(): void {
		// Create an alliance that is not the NHA
		$alliance = Alliance::createAlliance(1, 'Vet Help Alliance', true);
		self::assertFalse($alliance->isNHA());

		// Create an alliance that is the NHA
		$alliance = Alliance::createAlliance(1, NHA_ALLIANCE_NAME, true);
		self::assertTrue($alliance->isNHA());
	}

	public function test_isNpcForHire(): void {
		// Create an alliance that is not NPC-For-Hire
		$alliance = Alliance::createAlliance(1, 'The Expensivelancers', true);
		self::assertFalse($alliance->isNpcForHire());

		// Create an alliance that is the NPC-For-Hire
		$alliance = Alliance::createAlliance(1, NPC_FOR_HIRE_ALLIANCE_NAME, true);
		self::assertTrue($alliance->isNpcForHire());
	}

	public function test_incrementKills(): void {
		$alliance = Alliance::createAlliance(1, 'test');
		self::assertSame(0, $alliance->getKills());
		$alliance->incrementKills();
		self::assertSame(1, $alliance->getKills());
		// Force update to check database
		$alliance = Alliance::getAlliance($alliance->getAllianceID(), 1, forceUpdate: true);
		self::assertSame(1, $alliance->getKills());
	}

	public function test_incrementDeaths(): void {
		$alliance = Alliance::createAlliance(1, 'test');
		self::assertSame(0, $alliance->getDeaths());
		$alliance->incrementDeaths();
		self::assertSame(1, $alliance->getDeaths());
		// Force update to check database
		$alliance = Alliance::getAlliance($alliance->getAllianceID(), 1, forceUpdate: true);
		self::assertSame(1, $alliance->getDeaths());
	}

	public function test_decreaseBank_underflow(): void {
		$alliance = Alliance::createAlliance(1, 'test');
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Do not allow negative credits');
		$alliance->decreaseBank(1);
	}

	public function test_tryDecreaseBank_checks_current_balance(): void {
		$alliance = Alliance::createAlliance(1, 'Raider payments');
		$alliance->increaseBank(100);

		// Hold a stale copy while another withdrawal spends most of the balance.
		$fresh = Alliance::getAlliance($alliance->getAllianceID(), 1, forceUpdate: true);
		self::assertTrue($fresh->tryDecreaseBank(75));
		self::assertFalse($alliance->tryDecreaseBank(75));
		self::assertTrue($alliance->tryDecreaseBank(25));
		self::assertSame(0, $alliance->getBank());
	}

	public function test_increaseBank_decreaseBank(): void {
		$alliance = Alliance::createAlliance(1, 'test');
		self::assertSame(0, $alliance->getBank());

		// Test adding money
		$added = $alliance->increaseBank(300);
		self::assertSame(300, $added);
		self::assertSame(300, $alliance->getBank());
		// Force update to check database
		$alliance = Alliance::getAlliance($alliance->getAllianceID(), 1, forceUpdate: true);
		self::assertSame(300, $alliance->getBank());

		// Test removing money
		$alliance->decreaseBank(200);
		self::assertSame(100, $alliance->getBank());
		// Force update to check database
		$alliance = Alliance::getAlliance($alliance->getAllianceID(), 1, forceUpdate: true);
		self::assertSame(100, $alliance->getBank());

		// Test adding money over the limit
		$added = $alliance->increaseBank(MAX_MONEY);
		self::assertSame(MAX_MONEY - 100, $added);
		self::assertSame(MAX_MONEY, $alliance->getBank());
	}

}
