<?php declare(strict_types=1);

namespace SmrTest\lib;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Smr\Combat\Weapon\Weapon;
use Smr\Npc\NpcShipUpgrades;
use Smr\Player;
use Smr\Ship;

#[CoversClass(NpcShipUpgrades::class)]
class NpcShipUpgradesTest extends TestCase {

	/**
	 * @param list<int> $expectedWeapons
	 */
	#[TestWith([
		SHIP_TYPE_SLAYER,
		WEAPON_TYPE_HELL_BLASTER,
		[WEAPON_TYPE_HELL_BLASTER],
	])]
	#[TestWith([
		SHIP_TYPE_DEMONICA,
		WEAPON_TYPE_HELL_BLASTER,
		[
			WEAPON_TYPE_HELL_BLASTER,
			WEAPON_TYPE_PLANETARY_PULSE_LASER,
			WEAPON_TYPE_HUGE_PULSE_LASER,
			WEAPON_TYPE_HUGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
		],
	])]
	#[TestWith([
		SHIP_TYPE_DEMONICA,
		null,
		[
			WEAPON_TYPE_PLANETARY_PULSE_LASER,
			WEAPON_TYPE_HUGE_PULSE_LASER,
			WEAPON_TYPE_HUGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
		],
	])]
	public function test_equipWeapons_fills_hardpoints(
		int $shipTypeID,
		?int $firstWeaponID,
		array $expectedWeapons,
	): void {
		$player = $this->createStub(Player::class);
		$player->method('getGameID')->willReturn(1);
		$player->method('getShipTypeID')->willReturn($shipTypeID);
		$ship = new Ship($player);
		// Give ship a different existing weapon to verify that it is removed.
		$ship->addWeapon(Weapon::getWeapon(WEAPON_TYPE_LASER));

		NpcShipUpgrades::equipWeapons($ship, $firstWeaponID);

		self::assertSame(
			$expectedWeapons,
			array_map(fn($weapon) => $weapon->getWeaponTypeID(), $ship->getWeapons()),
		);
		self::assertFalse($ship->hasOpenWeaponSlots());
	}

}
