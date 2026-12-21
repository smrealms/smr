<?php declare(strict_types=1);

namespace Smr\PlanetTypes;

use Override;
use Smr\PlanetMenuOption;

class DefenseWorld extends PlanetType {

	public const array STRUCTURES = [
		PLANET_GENERATOR => [
			'max_amount' => 800,
			'base_time' => 2700,
			'credit_cost' => 500,
			'exp_gain' => 9,
		],
		PLANET_HANGAR => [
			'max_amount' => 3500,
			'base_time' => 5400,
			'credit_cost' => 500,
			'exp_gain' => 18,
		],
		PLANET_TURRET => [
			'max_amount' => 550,
			'base_time' => 18200,
			'credit_cost' => 5000,
			'exp_gain' => 54,
		],
		PLANET_BUNKER => [
			'max_amount' => 500,
			'base_time' => 2500,
			'credit_cost' => 250,
			'exp_gain' => 9,
		],
	];
	#[Override]
	protected function getStructureData(): array {
		return self::STRUCTURES;
	}
	#[Override]
	public function name(): string {
		return 'Defense World';
	}
	#[Override]
	public function imageLink(): string {
		return 'images/planet4.png';
	}
	#[Override]
	public function description(): string {
		return 'A fully armed and operational battle station loaded with excessive firepower.';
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
