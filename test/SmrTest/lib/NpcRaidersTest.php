<?php declare(strict_types=1);

namespace SmrTest\lib;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Smr\Combat\Results\Damage\WeaponDamage;
use Smr\Combat\Weapon\CombatDrones;
use Smr\Combat\Weapon\Weapon;
use Smr\Npc\NpcRaiders;
use Smr\Port;
use Smr\Ship;

#[CoversClass(NpcRaiders::class)]
class NpcRaidersTest extends TestCase {

	// The port can deal up to 100 damage from one turret and ten drones.
	#[TestWith([99, true])]
	#[TestWith([100, false])]
	#[TestWith([101, false])]
	public function test_isTargetLethal_only_when_damage_exceeds_defenses(
		int $defenses,
		bool $expectedLethal,
	): void {
		$turret = $this->createStub(Weapon::class);
		$turret->method('getModifiedDamageAgainstTarget')->willReturn(
			new WeaponDamage(shieldDamage: 90, armourDamage: 60, damageRollover: false),
		);
		$port = $this->createStub(Port::class);
		$port->method('getWeapons')->willReturn([$turret]);
		$port->method('hasCDs')->willReturn(true);
		$port->method('createCombatDrones')->willReturn(new CombatDrones(10, portPlanetDrones: true));

		$ship = $this->createStub(Ship::class);
		$ship->method('getDefense')->willReturn($defenses);

		self::assertSame($expectedLethal, NpcRaiders::isTargetLethal($ship, $port));
	}

}
