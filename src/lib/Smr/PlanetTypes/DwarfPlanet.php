<?php declare(strict_types=1);

namespace Smr\PlanetTypes;

use Override;
use Smr\PlanetMenuOption;

class DwarfPlanet extends PlanetType {

	public const array STRUCTURES = [
		PLANET_GENERATOR => [
			'max_amount' => 10,
			'base_time' => 10800,
			'credit_cost' => 100000,
			'exp_gain' => 90,
		],
		PLANET_HANGAR => [
			'max_amount' => 85,
			'base_time' => 21600,
			'credit_cost' => 100000,
			'exp_gain' => 180,
		],
		PLANET_TURRET => [
			'max_amount' => 5,
			'base_time' => 64800,
			'credit_cost' => 1000000,
			'exp_gain' => 540,
		],
	];
	#[Override]
	protected function getStructureData(): array {
		return self::STRUCTURES;
	}
	#[Override]
	public function name(): string {
		return 'Dwarf Planet';
	}
	#[Override]
	public function imageLink(): string {
		return 'images/planet3.png';
	}
	#[Override]
	public function description(): string {
		return 'A smaller than usual planet, with no native life present.';
	}
	#[Override]
	public function maxAttackers(): int {
		return 5;
	}
	#[Override]
	public function maxLanded(): int {
		return self::MAX_LANDED_UNLIMITED;
	}
	#[Override]
	public function menuOptions(): array {
		return PlanetMenuOption::cases();
	}

}
