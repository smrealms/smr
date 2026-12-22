<?php declare(strict_types=1);

namespace SmrTest\lib;

use Exception;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Smr\Combat\Results\Damage\NormalTakenDamage;
use Smr\Combat\Results\Damage\WeaponDamage;
use Smr\Database;
use Smr\Planet;
use Smr\PlanetTypes\PlanetTypeID;
use Smr\TradeGood;
use SmrTest\BaseIntegrationSpec;

#[CoversClass(Planet::class)]
class PlanetIntegrationTest extends BaseIntegrationSpec {

	#[Override]
	protected function tearDown(): void {
		Planet::clearCache();
	}

	public function test_createPlanet(): void {
		// Test arbitrary input
		$sectorID = 2;
		$gameID = 42;
		$typeID = PlanetTypeID::Dwarf;
		$inhabitableTime = 5;

		$planet = Planet::createPlanet($gameID, $sectorID, $typeID, $inhabitableTime);
		self::assertTrue($planet->exists());

		// Check properties set explicitly
		self::assertSame($gameID, $planet->getGameID());
		self::assertSame($sectorID, $planet->getSectorID());
		self::assertSame($typeID, $planet->getTypeID());
		self::assertSame($inhabitableTime, $planet->getInhabitableTime());
	}

	public function test_createPlanet_already_exists(): void {
		Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIsOrContains('Planet already exists');
		Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
	}

	public function test_removePlanet(): void {
		// Check that planet exists
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		self::assertTrue($planet->exists());

		Planet::removePlanet(1, 1);
		$planet = Planet::getPlanet(1, 1, true);
		self::assertFalse($planet->exists());
	}

	public function test_movePlanet(): void {
		$gameID = 42;
		$origSectorID = 1;
		$targetSectorID = 2;
		$planet = Planet::createPlanet($gameID, $origSectorID, typeID: PlanetTypeID::Dwarf, inhabitableTime: 5);
		$planet->setName('NPC planet');
		$planet->setOwnerPlayerID(7);
		$planet->setCredits(100);
		$planet->setBuilding(PLANET_GENERATOR, 2);
		$planet->update();

		$db = Database::getInstance();
		$db->insert('planet_has_weapon', [
			'game_id' => $gameID,
			'sector_id' => $origSectorID,
			'order_id' => 1,
			'weapon_type_id' => 1,
		]);
		$db->insert('player', [
			'account_id' => 1,
			'game_id' => $gameID,
			'player_id' => 1,
			'player_name' => 'Landed player',
			'sector_id' => $origSectorID,
			'land_on_planet' => $db->escapeBoolean(true),
			'last_active' => 0,
		]);

		Planet::movePlanet($gameID, $origSectorID, $targetSectorID);

		$movedPlanet = Planet::getPlanet($gameID, $targetSectorID);
		self::assertFalse(Planet::getPlanet($gameID, $origSectorID)->exists());
		self::assertTrue($movedPlanet->exists());
		self::assertSame('NPC planet', $movedPlanet->getDisplayName());
		self::assertSame(7, $movedPlanet->getOwnerPlayerID());
		self::assertSame(100, $movedPlanet->getCredits());
		self::assertSame(PlanetTypeID::Dwarf, $movedPlanet->getTypeID());
		self::assertSame(5, $movedPlanet->getInhabitableTime());
		self::assertSame(2, $movedPlanet->getBuilding(PLANET_GENERATOR));

		// Completed buildings, mounted weapons are also moved.
		self::assertSame(1, $db->count('planet_has_building', [
			'game_id' => $gameID,
			'sector_id' => $targetSectorID,
		]));
		self::assertSame(0, $db->count('planet_has_building', [
			'game_id' => $gameID,
			'sector_id' => $origSectorID,
		]));
		self::assertSame(1, $db->count('planet_has_weapon', [
			'game_id' => $gameID,
			'sector_id' => $targetSectorID,
		]));
		self::assertSame(0, $db->count('planet_has_weapon', [
			'game_id' => $gameID,
			'sector_id' => $origSectorID,
		]));

		// Landed players are also moved.
		$movedPlayer = $db->select('player', [
			'account_id' => 1,
			'game_id' => $gameID,
		])->record();
		self::assertSame($targetSectorID, $movedPlayer->getInt('sector_id'));
		self::assertTrue($movedPlayer->getBoolean('land_on_planet'));
	}

	public function test_name(): void {
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		// Check default name
		self::assertSame('Unknown', $planet->getDisplayName());

		// Set a new name (include non-HTML-safe character)
		$planet->setName('Test&');
		self::assertSame('Test&amp;', $planet->getDisplayName());
	}

	public function test_owner(): void {
		// Check default owner
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		self::assertFalse($planet->hasOwner());
		self::assertSame(0, $planet->getOwnerPlayerID());

		// Set a new owner
		$ownerID = 3;
		$planet->setOwnerPlayerID($ownerID);
		self::assertTrue($planet->hasOwner());
		self::assertSame($ownerID, $planet->getOwnerPlayerID());

		// Remove the owner again
		$planet->removeOwner();
		self::assertFalse($planet->hasOwner());
		self::assertSame(0, $planet->getOwnerPlayerID());
	}

	public function test_password(): void {
		// Check default password
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		self::assertSame('', $planet->getPassword());

		// Set a new password
		$password = 'test';
		$planet->setPassword($password);
		self::assertSame($password, $planet->getPassword());

		// Remove the password again
		$planet->removePassword();
		self::assertSame('', $planet->getPassword());
	}

	public function test_credits(): void {
		// Check default credits
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		self::assertSame(0, $planet->getCredits());

		// Check increase/decrease credits
		$planet->increaseCredits(100);
		self::assertSame(100, $planet->getCredits());
		$planet->increaseCredits(50);
		self::assertSame(150, $planet->getCredits());
		$planet->decreaseCredits(50);
		self::assertSame(100, $planet->getCredits());
	}

	public function test_bonds(): void {
		// Check default bond
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		self::assertSame(0, $planet->getBonds());

		// Check increase/decrease bonds
		$planet->increaseBonds(100);
		self::assertSame(100, $planet->getBonds());
		$planet->increaseBonds(50);
		self::assertSame(150, $planet->getBonds());
		$planet->decreaseBonds(50);
		self::assertSame(100, $planet->getBonds());
	}

	public function test_bond_maturity(): void {
		// Check default maturity
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		self::assertSame(0, $planet->getMaturity());

		// Set a new bond maturity
		$maturity = time();
		$planet->setMaturity($maturity);
		self::assertSame($maturity, $planet->getMaturity());
	}

	public function test_stockpile(): void {
		// Check default stockpile
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		self::assertFalse($planet->hasStockpile());
		self::assertSame([], $planet->getStockpile());
		foreach (TradeGood::getAllIDs() as $goodID) {
			self::assertFalse($planet->hasStockpile($goodID));
			self::assertSame(0, $planet->getStockpile($goodID));
		}

		// Setting 0 still counts as empty
		$planet->setStockpile(GOODS_ORE, 0);
		self::assertFalse($planet->hasStockpile());
		self::assertFalse($planet->hasStockpile(GOODS_ORE));

		// Check increase stockpile
		$planet->increaseStockpile(GOODS_ORE, 50);
		self::assertTrue($planet->hasStockpile());
		self::assertSame([GOODS_ORE => 50], $planet->getStockpile());
		foreach (TradeGood::getAllIDs() as $goodID) {
			if ($goodID === GOODS_ORE) {
				self::assertTrue($planet->hasStockpile($goodID));
				self::assertSame(50, $planet->getStockpile($goodID));
			} else {
				self::assertFalse($planet->hasStockpile($goodID));
				self::assertSame(0, $planet->getStockpile($goodID));
			}
		}

		// Check decrease stockpile
		$planet->decreaseStockpile(GOODS_ORE, 10);
		self::assertTrue($planet->hasStockpile());
		self::assertSame([GOODS_ORE => 40], $planet->getStockpile());
		foreach (TradeGood::getAllIDs() as $goodID) {
			if ($goodID === GOODS_ORE) {
				self::assertTrue($planet->hasStockpile($goodID));
				self::assertSame(40, $planet->getStockpile($goodID));
			} else {
				self::assertFalse($planet->hasStockpile($goodID));
				self::assertSame(0, $planet->getStockpile($goodID));
			}
		}

		// Check remaining stockpile (ore: 600 - 40)
		self::assertSame(560, $planet->getRemainingStockpile(GOODS_ORE));
	}

	public function test_setStockpile_throws_when_negative(): void {
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Trying to set negative stockpile.');
		$planet->setStockpile(GOODS_ORE, -20);
	}

	public function test_setBuilding_throws_when_negative(): void {
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Cannot set negative number of buildings.');
		$planet->setBuilding(PLANET_HANGAR, -1);
	}

	public function test_destroyBuilding_throws_when_invalid(): void {
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Cannot set negative number of buildings.');
		$planet->destroyBuilding(PLANET_TURRET, 1);
	}

	public function test_checkForDowngrade(): void {
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);

		// If we don't do enough damage, we should never downgrade
		self::assertSame([], $planet->checkForDowngrade(0));

		// With no buildings, this should always return empty
		self::assertSame([], $planet->checkForDowngrade(100 * Planet::DAMAGE_NEEDED_FOR_DOWNGRADE_CHANCE));

		// Give the planet 2 structures, and destroy them both
		$planet->setBuilding(PLANET_GENERATOR, 2);
		srand(126); // seed rand for reproducibility
		$result = $planet->checkForDowngrade(2 * Planet::DAMAGE_NEEDED_FOR_DOWNGRADE_CHANCE);
		self::assertSame([PLANET_GENERATOR => 2], $result);
	}

	public function test_buildings(): void {
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);

		// Tests with no buildings
		self::assertFalse($planet->hasBuilding(PLANET_HANGAR));
		self::assertSame(0, $planet->getBuilding(PLANET_HANGAR));
		self::assertSame(0.0, $planet->getLevel());

		// Add some hangars
		$planet->increaseBuilding(PLANET_HANGAR, 4);
		self::assertTrue($planet->hasBuilding(PLANET_HANGAR));
		self::assertSame(4, $planet->getBuilding(PLANET_HANGAR));
		self::assertSame(4 / 3, $planet->getLevel());

		// Destroy some hangars
		$planet->destroyBuilding(PLANET_HANGAR, 2);
		self::assertTrue($planet->hasBuilding(PLANET_HANGAR));
		self::assertSame(2, $planet->getBuilding(PLANET_HANGAR));
		self::assertSame(2 / 3, $planet->getLevel());
	}

	public function test_defenses(): void {
		// Make a Defense World planet
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Defense, 1);

		// Add buildings so that we can add defenses
		$planet->increaseBuilding(PLANET_GENERATOR, 1);
		$planet->increaseBuilding(PLANET_HANGAR, 1);
		$planet->increaseBuilding(PLANET_BUNKER, 1);

		// Make sure there are no defenses to start
		self::assertSame(0, $planet->getShields());
		self::assertFalse($planet->hasShields());
		self::assertSame(0, $planet->getCDs());
		self::assertFalse($planet->hasCDs());
		self::assertSame(0, $planet->getArmour());
		self::assertFalse($planet->hasArmour());

		// Increase shields
		$planet->increaseShields(10);
		self::assertSame(10, $planet->getShields());
		self::assertTrue($planet->hasShields());

		// Don't increase shields
		$planet->increaseShields(0);
		self::assertSame(10, $planet->getShields());

		// Decrease shields
		$planet->decreaseShields(2);
		self::assertSame(8, $planet->getShields());

		// Make sure we can't go above the Generator limit
		$planet->setShields(PLANET_GENERATOR_SHIELDS + 1);
		self::assertSame(PLANET_GENERATOR_SHIELDS, $planet->getShields());

		// Make sure we can't go below 0 shields
		$planet->setShields(-1);
		self::assertSame(0, $planet->getShields());

		// Increase CDs
		$planet->increaseCDs(5);
		self::assertSame(5, $planet->getCDs());
		self::assertTrue($planet->hasCDs());

		// Don't increase CDs
		$planet->increaseCDs(0);
		self::assertSame(5, $planet->getCDs());

		// Decrease CDs
		$planet->decreaseCDs(3);
		self::assertSame(2, $planet->getCDs());

		// Make sure we can't go above the Hangar limit
		$planet->setCDs(PLANET_HANGAR_DRONES + 1);
		self::assertSame(PLANET_HANGAR_DRONES, $planet->getCDs());

		// Make sure we can't go below 0 CDs
		$planet->setCDs(-1);
		self::assertSame(0, $planet->getCDs());

		// Increase armour
		$planet->increaseArmour(15);
		self::assertSame(15, $planet->getArmour());
		self::assertTrue($planet->hasArmour());

		// Don't increase armour
		$planet->increaseArmour(0);
		self::assertSame(15, $planet->getArmour());

		// Decrease armour
		$planet->decreaseArmour(4);
		self::assertSame(11, $planet->getArmour());

		// Make sure we can't go above the Bunker limit
		$planet->setArmour(PLANET_BUNKER_ARMOUR + 1);
		self::assertSame(PLANET_BUNKER_ARMOUR, $planet->getArmour());

		// Make sure we can't go below 0 armour
		$planet->setArmour(-1);
		self::assertSame(0, $planet->getArmour());
	}

	/**
	 * @param array<int, int> $expected
	 */
	#[DataProvider('provider_getMaxBuildings')]
	public function test_getMaxBuildings(PlanetTypeID $planetType, array $expected): void {
		$planet = Planet::createPlanet(1, 1, $planetType, 1);
		self::assertSame($expected, $planet->getMaxBuildings());
	}

	/**
	 * @return array<array{PlanetTypeID, array<int, int>}>
	 */
	public static function provider_getMaxBuildings(): array {
		return [
			[
				PlanetTypeID::Terran,
				[
					PLANET_GENERATOR => 25,
					PLANET_HANGAR => 100,
					PLANET_TURRET => 10,
				],
			],
			[
				PlanetTypeID::Arid,
				[
					PLANET_GENERATOR => 25,
					PLANET_BUNKER => 25,
					PLANET_TURRET => 15,
				],
			],
		];
	}

	public function test_setBuildingsToMax(): void {
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		self::assertSame(0., $planet->getLevel());
		self::assertFalse($planet->atMaxLevel());
		$planet->setBuildingsToMax();
		self::assertSame($planet->getMaxLevel(), $planet->getLevel());
		self::assertTrue($planet->atMaxLevel());
		self::assertSame($planet->getMaxBuildings(), $planet->getBuildings());
	}

	public function test_setDefensesToMax(): void {
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Terran, 1);
		$planet->setBuildingsToMax();
		$planet->setDefensesToMax();
		self::assertSame($planet->getMaxShields(), $planet->getShields());
		self::assertSame($planet->getMaxCDs(), $planet->getCDs());
		self::assertSame($planet->getMaxArmour(), $planet->getArmour());
	}

	/**
	 * @param \Smr\Combat\Results\Damage\WeaponDamage $damage
	 * @param \Smr\Combat\Results\Damage\NormalTakenDamage $expected
	 */
	#[DataProvider('dataProvider_takeDamage')]
	public function test_takeDamage(string $case, WeaponDamage $damage, NormalTakenDamage $expected, int $shields, int $cds, int $armour): void {
		// Set up a port with a fixed amount of defenses
		$planet = Planet::createPlanet(1, 1, PlanetTypeID::Defense, 1);
		$planet->setBuilding(PLANET_GENERATOR, 1);
		$planet->setBuilding(PLANET_HANGAR, 2);
		$planet->setBuilding(PLANET_BUNKER, 1);
		$planet->setShields($shields);
		$planet->setCDs($cds);
		$planet->setArmour($armour);
		// Test taking damage
		$result = $planet->takeDamage($damage);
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
					killingShot: true,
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

}
