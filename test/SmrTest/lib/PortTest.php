<?php declare(strict_types=1);

namespace SmrTest\lib;

use Exception;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Smr\Combat\Results\Damage\NormalTakenDamage;
use Smr\Combat\Results\Damage\WeaponDamage;
use Smr\Combat\Results\Kill\PortDestroyedByPlayer;
use Smr\Container\DiContainer;
use Smr\Database;
use Smr\Epoch;
use Smr\Game;
use Smr\Port;
use Smr\Sector;
use Smr\Ship;
use Smr\TransactionType;

#[CoversClass(Port::class)]
class PortTest extends TestCase {

	#[Override]
	protected function tearDown(): void {
		Port::clearCache();
		DiContainer::initialize(false);
	}

	#[Override]
	public static function tearDownAfterClass(): void {
		Sector::clearCache();
		Game::clearCache();
	}

	public function test_new_port_does_not_exist_yet(): void {
		$port = Port::createPort(1, 1);
		self::assertFalse($port->exists());
	}

	public function test_getDefenseRating_uses_restock_capacity(): void {
		$now = 10_000;
		$epoch = $this->createStub(Epoch::class);
		$epoch->method('getTime')->willReturn($now);
		DiContainer::getContainer()->set(Epoch::class, $epoch);
		$port = Port::createPort(gameID: 1, sectorID: 1);
		$port->setLevel(3);
		$port->setCredits(10_000_000);
		$port->setReinforceTime($now + 1000);
		$port->setShields(100);
		$port->setArmour(200);
		$port->setCDs(50);

		// Level 3 and ten million credits give 500 + 3 * 700 + 250 defenses
		// and 725 + 3 * 100 + 25 drones. Reinforcements have not arrived yet.
		self::assertSame(2850, $port->getMaxShields());
		self::assertSame(2850, $port->getMaxArmour());
		self::assertSame(1050, $port->getMaxCDs());
		self::assertSame(89, $port->getMaxDefenseRating());
		self::assertSame(5, $port->getDefenseRating());
		// Six 125/125 turrets and 50 drones doing one damage each.
		self::assertSame(39, $port->getAttackRating());

		// Halfway through the 30-minute federal defense bonus, half remains.
		$port->setReinforceTime($now - 900);
		self::assertSame(4850, $port->getMaxShields());
		self::assertSame(1250, $port->getMaxCDs());

		// Simulate a fully reinforced port starting a new raid. attackedBy()
		// overwrites the previous reinforcement time with the next arrival.
		$port->setShields($port->getMaxShields());
		$port->setArmour($port->getMaxArmour());
		$port->setCDs($port->getMaxCDs());
		$port->setReinforceTime($now + 900); // Five minutes per level.

		// The original reinforced capacity is lost, but the actual defenses
		// remain. Fixing this would require storing the original capacity in
		// the database. For now, max defenses equal the current defenses
		// whenever they exceed the normal restock capacity.
		self::assertSame(4850, $port->getMaxShields());
		self::assertSame(4850, $port->getMaxArmour());
		self::assertSame(1250, $port->getMaxCDs());

		// The bar stays full as defenses drop until normal capacity is reached.
		$port->decreaseShields(1000);
		self::assertSame(3850, $port->getShields());
		self::assertSame(3850, $port->getMaxShields());
		$port->decreaseShields(2000);
		self::assertSame(1850, $port->getShields());
		self::assertSame(2850, $port->getMaxShields());
	}

	public function test_getReinforcePercent_tracks_remaining_federal_bonus(): void {
		$now = 10_000;
		$epoch = $this->createStub(Epoch::class);
		$epoch->method('getTime')->willReturn($now);
		DiContainer::getContainer()->set(Epoch::class, $epoch);
		$port = Port::createPort(gameID: 1, sectorID: 1);

		// Reinforcements contribute only after arrival.
		$port->setReinforceTime($now + 1);
		self::assertSame(0.0, $port->getReinforcePercent());
		$port->setReinforceTime($now);
		self::assertSame(0.0, $port->getReinforcePercent());

		// The bonus decays linearly over 30 minutes (1800 seconds).
		$port->setReinforceTime($now - 1);
		self::assertSame(1799 / 1800, $port->getReinforcePercent());
		$port->setReinforceTime($now - 900);
		self::assertSame(0.5, $port->getReinforcePercent());
		$port->setReinforceTime($now - 1800);
		self::assertSame(0.0, $port->getReinforcePercent());
		$port->setReinforceTime($now - 1801);
		self::assertSame(0.0, $port->getReinforcePercent());
	}

	public function test_port_primary_keys(): void {
		// Ports are keyed on game ID and sector ID
		$gameID = 2;
		$sectorID = 3;
		$port = Port::createPort($gameID, $sectorID);
		self::assertSame($gameID, $port->getGameID());
		self::assertSame($sectorID, $port->getSectorID());
	}

	public function test_setRaceID(): void {
		$port = Port::createPort(1, 1);
		// New ports start as Neutral
		self::assertSame(RACE_NEUTRAL, $port->getRaceID());
		// Then check changing the race
		$port->setRaceID(RACE_HUMAN);
		self::assertSame(RACE_HUMAN, $port->getRaceID());
	}

	public function test_addPortGood(): void {
		// When we add the good
		$port = Port::createPort(1, 1);
		$port->addPortGood(GOODS_ORE, TransactionType::Buy);
		// Insert smaller ID port good second to test sorting
		$port->addPortGood(GOODS_WOOD, TransactionType::Sell);
		self::assertSame([GOODS_WOOD, GOODS_ORE], $port->getAllGoodIDs());
		self::assertSame([GOODS_WOOD], $port->getSellGoodIDs());
		self::assertSame([GOODS_ORE], $port->getBuyGoodIDs());
	}

	/**
	 * @param array<int> $removeGoodIDs
	 * @param array<int> $sellRemain
	 * @param array<int> $buyRemain
	 */
	#[DataProvider('provider_removePortGood')]
	public function test_removePortGood(array $removeGoodIDs, array $sellRemain, array $buyRemain): void {
		// Set up a port with a couple goods
		$port = Port::createPort(1, 1);
		$port->addPortGood(GOODS_WOOD, TransactionType::Sell);
		$port->addPortGood(GOODS_ORE, TransactionType::Buy);
		foreach ($removeGoodIDs as $goodID) {
			$port->removePortGood($goodID);
		}
		self::assertSame($sellRemain, $port->getSellGoodIDs());
		self::assertSame($buyRemain, $port->getBuyGoodIDs());
		self::assertSame(array_merge($sellRemain, $buyRemain), $port->getAllGoodIDs());
	}

	/**
	 * @return array<array<array<int>>>
	 */
	public static function provider_removePortGood(): array {
		return [
			// Remove a good that the port doesn't have
			[[GOODS_CIRCUITRY], [GOODS_WOOD], [GOODS_ORE]],
			// Remove a buyable good
			[[GOODS_WOOD], [], [GOODS_ORE]],
			// Remove a sellable good
			[[GOODS_ORE], [GOODS_WOOD], []],
			// Remove both goods
			[[GOODS_WOOD, GOODS_ORE], [], []],
		];
	}

	#[TestWith([TransactionType::Buy])]
	#[TestWith([TransactionType::Sell])]
	public function test_getGoodTransaction(TransactionType $transaction): void {
		$port = Port::createPort(1, 1);
		$port->addPortGood(GOODS_ORE, $transaction);
		self::assertSame($transaction, $port->getGoodTransaction(GOODS_ORE));
	}

	public function test_getGoodTransaction_throws_if_port_does_not_have_good(): void {
		// New ports don't have any goods yet, so this will throw on any good
		$port = Port::createPort(1, 1);
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Port does not trade goodID 3');
		$port->getGoodTransaction(GOODS_ORE);
	}

	public function test_setPortGoods(): void {
		$port = Port::createPort(1, 1);
		$port->setLevel(1);

		// By default, a port's goods are empty
		self::assertSame([], $port->getGoodTransactions());

		// If we try to add an out-of-order good, we don't modify the port
		// and we return false.
		$badGoods = [
			GOODS_TEXTILES => TransactionType::Buy,
		];
		self::assertFalse($port->setPortGoods($badGoods));
		self::assertSame([], $port->getGoodTransactions());

		// If we add valid goods, the port is properly modified
		// (A level 1 port requires 3 goods)
		$validGoods = [
			GOODS_WOOD => TransactionType::Buy,
			GOODS_FOOD => TransactionType::Buy,
			GOODS_ORE => TransactionType::Sell,
		];
		self::assertTrue($port->setPortGoods($validGoods));
		self::assertSame($validGoods, $port->getGoodTransactions());

		// If we specify new goods, they are completely overriden
		$validGoods2 = [
			GOODS_WOOD => TransactionType::Sell, // opposite transaction
			GOODS_FOOD => TransactionType::Buy, // same transaction
			GOODS_SLAVES => TransactionType::Buy, // different good
		];
		self::assertTrue($port->setPortGoods($validGoods2));
		self::assertSame($validGoods2, $port->getGoodTransactions());
	}

	public function test_shields(): void {
		$port = Port::createPort(1, 1);
		// newly created ports start with no shields
		self::assertSame(0, $port->getShields());
		self::assertFalse($port->hasShields());

		// Test setting shields explicitly
		$port->setShields(100);
		self::assertSame(100, $port->getShields());
		self::assertTrue($port->hasShields());

		// Test decreasing shields
		$port->decreaseShields(2);
		self::assertSame(98, $port->getShields());
	}

	public function test_cds(): void {
		$port = Port::createPort(1, 1);
		// newly created ports start with no CDs
		self::assertSame(0, $port->getCDs());
		self::assertFalse($port->hasCDs());

		// Test setting CDs explicitly
		$port->setCDs(100);
		self::assertSame(100, $port->getCDs());
		self::assertTrue($port->hasCDs());

		// Test decreasing CDs
		$port->decreaseCDs(2);
		self::assertSame(98, $port->getCDs());
	}

	public function test_armour(): void {
		$port = Port::createPort(1, 1);
		// newly created ports start with no armour
		self::assertSame(0, $port->getArmour());
		self::assertFalse($port->hasArmour());

		// Test setting shields explicitly
		$port->setArmour(100);
		self::assertSame(100, $port->getArmour());
		self::assertTrue($port->hasArmour());

		// Test decreasing shields
		$port->decreaseArmour(2);
		self::assertSame(98, $port->getArmour());
	}

	/**
	 * @param \Smr\Combat\Results\Damage\WeaponDamage $damage
	 * @param \Smr\Combat\Results\Damage\NormalTakenDamage $expected
	 */
	#[DataProvider('dataProvider_takeDamage')]
	public function test_takeDamage(string $case, WeaponDamage $damage, NormalTakenDamage $expected, int $shields, int $cds, int $armour): void {
		// Set up a port with a fixed amount of defenses
		$port = Port::createPort(1, 1);
		$port->setShields($shields);
		$port->setCDs($cds);
		$port->setArmour($armour);
		// Test taking damage
		$result = $port->takeDamage($damage);
		self::assertEquals($expected, $result, $case);
	}

	/**
	 * @return array<array{0: string, 1: \Smr\Combat\Results\Damage\WeaponDamage, 2: \Smr\Combat\Results\Damage\NormalTakenDamage, 3: int, 4: int, 5: int}>
	 */
	public static function dataProvider_takeDamage(): array {
		return [
			[
				'Do overkill damage (e.g. 1000 drone damage)',
				new WeaponDamage(
					shieldDamage: 1000,
					armourDamage: 1000,
					damageRollover: true,
				),
				new NormalTakenDamage(
					killingShot: true,
					targetAlreadyDead: false,
					shieldDamage: 100,
					combatDroneDamage: 30,
					numCombatDrones: 10,
					hasCombatDrones: false,
					armourDamage: 100,
					totalDamage: 230,
				),
				100, 10, 100,
			],
			[
				'Do exactly lethal damage (e.g. 230 drone damage)',
				new WeaponDamage(
					shieldDamage: 230,
					armourDamage: 230,
					damageRollover: true,
				),
				new NormalTakenDamage(
					killingShot: true,
					targetAlreadyDead: false,
					shieldDamage: 100,
					combatDroneDamage: 30,
					numCombatDrones: 10,
					hasCombatDrones: false,
					armourDamage: 100,
					totalDamage: 230,
				),
				100, 10, 100,
			],
			[
				'Do damage to drones behind shields (e.g. armour-only weapon)',
				new WeaponDamage(
					shieldDamage: 0,
					armourDamage: 100,
					damageRollover: false,
				),
				new NormalTakenDamage(
					killingShot: false,
					targetAlreadyDead: false,
					shieldDamage: 0,
					combatDroneDamage: 18,
					numCombatDrones: 6,
					hasCombatDrones: true,
					armourDamage: 0,
					totalDamage: 18,
				),
				100, 10, 100,
			],
			[
				'Do NOT do damage to armour behind shields (e.g. armour-only weapon)',
				new WeaponDamage(
					shieldDamage: 0,
					armourDamage: 100,
					damageRollover: false,
				),
				new NormalTakenDamage(
					killingShot: false,
					targetAlreadyDead: false,
					shieldDamage: 0,
					combatDroneDamage: 0,
					numCombatDrones: 0,
					hasCombatDrones: false,
					armourDamage: 0,
					totalDamage: 0,
				),
				100, 0, 100,
			],
			[
				'Overkill shield damage only (e.g. shield/armour weapon)',
				new WeaponDamage(
					shieldDamage: 150,
					armourDamage: 150,
					damageRollover: false,
				),
				new NormalTakenDamage(
					killingShot: false,
					targetAlreadyDead: false,
					shieldDamage: 100,
					combatDroneDamage: 0,
					numCombatDrones: 0,
					hasCombatDrones: true,
					armourDamage: 0,
					totalDamage: 100,
				),
				100, 10, 100,
			],
			[
				'Overkill CD damage only (e.g. shield/armour weapon)',
				new WeaponDamage(
					shieldDamage: 150,
					armourDamage: 150,
					damageRollover: false,
				),
				new NormalTakenDamage(
					killingShot: false,
					targetAlreadyDead: false,
					shieldDamage: 0,
					combatDroneDamage: 30,
					numCombatDrones: 10,
					hasCombatDrones: false,
					armourDamage: 0,
					totalDamage: 30,
				),
				0, 10, 100,
			],
			[
				'Overkill armour damage only (e.g. shield/armour weapon)',
				new WeaponDamage(
					shieldDamage: 150,
					armourDamage: 150,
					damageRollover: false,
				),
				new NormalTakenDamage(
					killingShot: true,
					targetAlreadyDead: false,
					shieldDamage: 0,
					combatDroneDamage: 0,
					numCombatDrones: 0,
					hasCombatDrones: false,
					armourDamage: 100,
					totalDamage: 100,
				),
				0, 0, 100,
			],
			[
				'Target is already dead',
				new WeaponDamage(
					shieldDamage: 100,
					armourDamage: 100,
					damageRollover: true,
				),
				new NormalTakenDamage(
					killingShot: false,
					targetAlreadyDead: true,
					shieldDamage: 0,
					combatDroneDamage: 0,
					numCombatDrones: 0,
					hasCombatDrones: false,
					armourDamage: 0,
					totalDamage: 0,
				),
				0, 0, 0,
			],
		];
	}

	/**
	 * Ensure that the state of the port is self-consistent when it is
	 * destroyed and loses a level in the same attack.
	 */
	public function test_port_loses_level_on_raid_killshot(): void {
		// We're not testing database modifications, so stub it
		$db = $this->createStub(Database::class);
		DiContainer::getContainer()->set(Database::class, $db);

		// Make objects that must be accessed statically (can't be mocked)
		Sector::createSector(1, 1);
		Game::createGame(1)->setGameTypeID(Game::GAME_TYPE_DEFAULT);

		// Set up the port
		$portLevel = 3;
		$port = Port::createPort(1, 1);
		$port->upgradeToLevel($portLevel);

		// Imitate the scenario of de-leveling a port in the same attack that
		// destroys the port. While there's a lot we could verify here, most
		// important is to make sure that it doesn't throw.
		$ship = $this->createStub(Ship::class);
		$result = $port->killBy($ship);
		$port->upgradeToLevel($portLevel - 1);
		$port->update();

		self::assertInstanceOf(PortDestroyedByPlayer::class, $result);
	}

	#[TestWith([true, 1, true])]
	#[TestWith([true, 2, false])]
	#[TestWith([false, 1, false])]
	#[TestWith([false, 2, false])]
	public function test_canBeDestroyed(bool $destroyPorts, int $level, bool $canBeDestroyed): void {
		Game::createGame(1)->setDestroyPorts($destroyPorts);
		$port = Port::createPort(1, 1);
		$port->setLevel($level);
		self::assertSame($port->canBeDestroyed(), $canBeDestroyed);
	}

}
