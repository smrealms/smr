<?php declare(strict_types=1);

namespace Smr\PlanetTypes;

/**
 * Backing values are stored in planet.planet_type_id and in SMR map files.
 * Keep existing values stable when adding planet types.
 */
enum PlanetTypeID: int {

	case Terran = 1;
	case Arid = 2;
	case Dwarf = 3;
	case Defense = 4;
	case Proto = 5;
	case Outpost = 6;

}
