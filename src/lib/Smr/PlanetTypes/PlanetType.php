<?php declare(strict_types=1);

namespace Smr\PlanetTypes;

use Exception;
use Smr\PlanetStructureType;

/**
 * Defines intrinsic properties of planet types.
 */
abstract class PlanetType {

	public const int MAX_LANDED_UNLIMITED = -1;

	/**
	 * Returns the properties of all the structures this planet type can build.
	 *
	 * We could access static::STRUCTURES directly (late static binding), but
	 * that confuses static analyzers, since there is no STRUCTURES const in
	 * the base class (nor should there be).
	 *
	 * @return array<int, array<string, int>>
	 */
	abstract protected function getStructureData(): array;

	abstract public function name(): string;
	abstract public function imageLink(): string;
	abstract public function description(): string;
	abstract public function maxAttackers(): int;
	abstract public function maxLanded(): int;

	/**
	 * @return array<\Smr\PlanetMenuOption>
	 */
	abstract public function menuOptions(): array;

	/** @var array<int, PlanetStructureType> */
	private array $structures;

	public static function getTypeInfo(PlanetTypeID $typeID): self {
		return match ($typeID) {
			PlanetTypeID::Terran => new TerranPlanet(),
			PlanetTypeID::Arid => new AridPlanet(),
			PlanetTypeID::Dwarf => new DwarfPlanet(),
			PlanetTypeID::Defense => new DefenseWorld(),
			PlanetTypeID::Proto => new ProtoPlanet(),
			PlanetTypeID::Outpost => new SentinelOutpost(),
		};
	}

	/**
	 * Access properties of structures that this planet type can build.
	 *
	 * @return \Smr\PlanetStructureType|array<int, PlanetStructureType>
	 */
	public function structureTypes(?int $structureID = null): PlanetStructureType|array {
		if (!isset($this->structures)) {
			foreach ($this->getStructureData() as $ID => $Info) {
				$this->structures[$ID] = new PlanetStructureType($ID, $Info);
			}
		}
		if ($structureID === null) {
			return $this->structures;
		}
		if (isset($this->structures[$structureID])) {
			return $this->structures[$structureID];
		}
		throw new Exception('Structure not supported on this planet type: ' . $structureID);
	}

	/**
	 * Is this planet type permanently destroyed when its defenses are breached?
	 */
	public function hasPermanentDestruction(): bool {
		return false;
	}

}
