<?php declare(strict_types=1);

namespace Smr\PlanetTypes;

use Override;
use Smr\PlanetMenuOption;

class TerranPlanet extends PlanetType {

	public const array STRUCTURES = [
		PLANET_GENERATOR => [
			'max_amount' => 25,
			'base_time' => 10800,
			'credit_cost' => 100000,
			'exp_gain' => 90,
		],
		PLANET_HANGAR => [
			'max_amount' => 100,
			'base_time' => 21600,
			'credit_cost' => 100000,
			'exp_gain' => 180,
		],
		PLANET_TURRET => [
			'max_amount' => 10,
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
		return 'Terran Planet';
	}
	#[Override]
	public function imageLink(): string {
		return 'images/planet1.png';
	}
	#[Override]
	public function description(): string {
		return 'A lush world, with forests, seas, sweeping meadows, and indigenous lifeforms.';
	}
	#[Override]
	public function maxAttackers(): int {
		return 10;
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
