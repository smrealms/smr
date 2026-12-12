<?php declare(strict_types=1);

use React\EventLoop\StreamSelectLoop;
use Smr\Combat\Weapon\Weapon;
use Smr\Container\DiContainer;
use Smr\Database;
use Smr\Epoch;
use Smr\Exceptions\PathNotFound;
use Smr\Galaxy;
use Smr\Location;
use Smr\Npc\Exceptions\AbandonTradeRoute;
use Smr\Npc\Exceptions\FinalAction;
use Smr\Npc\Exceptions\ForwardAction;
use Smr\Npc\NpcDriver;
use Smr\Npc\NpcShipUpgrades;
use Smr\Npc\NpcType;
use Smr\Npc\NpcWorker;
use Smr\Npc\ScheduleRaiders;
use Smr\Npc\ScheduleTraders;
use Smr\Page\Page;
use Smr\Page\PlayerPageProcessor;
use Smr\Pages\Account\ErrorDisplay;
use Smr\Pages\Player\CargoDumpProcessor;
use Smr\Pages\Player\CurrentSector;
use Smr\Pages\Player\PlotCourseConventionalProcessor;
use Smr\Pages\Player\SectorMoveProcessor;
use Smr\Pages\Player\ShopGoodsProcessor;
use Smr\PlanetTypes\PlanetType;
use Smr\Player;
use Smr\Plotter;
use Smr\Port;
use Smr\Race;
use Smr\Routes\MultiplePortRoute;
use Smr\Routes\RouteGenerator;
use Smr\Sector;
use Smr\Session;
use Smr\TradeGood;
use Smr\TransactionType;
use Smr\TypeHelpers\Type;

function overrideForward(Page $page): never {
	global $forwardedPage;
	$forwardedPage = $page;
	if ($page instanceof ErrorDisplay) {
		// We hit a create_error - this shouldn't happen for an NPC often,
		// for now we want to throw an exception for it for testing.
		debug('Hit an error');
		throw new Exception($page->message);
	}
	// We have to throw the exception to get back up the stack,
	// otherwise we quickly hit problems of overflowing the stack.
	throw new ForwardAction();
}
const OVERRIDE_FORWARD = true;

// global config
require_once(realpath(__DIR__) . '/../../bootstrap.php');

// Enable NPC-specific conditions
DiContainer::getContainer()->set('NPC_SCRIPT', true);

// Raise exceptions for all types of errors for improved error reporting
// and to attempt to shut down the NPCs cleanly on errors.
set_error_handler(exception_error_handler(...));

try {
	$options = getopt('', ['worker:', 'type:']);
	$usage = 'Usage: php npc.php [--worker PLAYER_ID --type ' . implode('|', array_column(NpcType::cases(), 'value')) . ']';
	if ($options === false) {
		throw new InvalidArgumentException($usage);
	}
	$isWorker = array_key_exists('worker', $options);

	if (!$isWorker) {
		$runner = new NpcDriver(
			new StreamSelectLoop(),
			[new ScheduleTraders(), new ScheduleRaiders()],
		);
	} else {
		if (!is_string($options['worker']) || !is_string($options['type'])) {
			throw new InvalidArgumentException($usage);
		}
		$runner = new NpcWorker(
			playerID: str2int($options['worker']),
			expectedType: NpcType::from($options['type']),
		);
	}

	$runner->run();
} catch (Throwable $e) {
	logException($e);
	exit(1);
}

function debug(string $message, mixed $debugObject = null): void {
	echo date('Y-m-d H:i:s ') . '[pid ' . getmypid() . '] '
		. $message . ($debugObject !== null ? EOL . var_export($debugObject, true) : '') . EOL;
	if (NPC_LOG_TO_DATABASE) {
		$session = Session::getInstance();
		$accountID = $session->getAccountID();
		$page = $session->getCurrentPage();
		$db = Database::getInstance();
		$logID = $db->insertAutoIncrement('npc_logs', [
			'script_id' => defined('SCRIPT_ID') ? SCRIPT_ID : 0,
			'npc_id' => $accountID,
			'time' => date('Y-m-d H:i:s'),
			'message' => $message,
			'debug_info' => var_export($debugObject, true),
			'var' => var_export($page, true),
		]);

		// On the first call to debug, we need to update the script_id retroactively
		if (!defined('SCRIPT_ID')) {
			define('SCRIPT_ID', $logID);
			$db->update(
				'npc_logs',
				['script_id' => SCRIPT_ID],
				['log_id' => SCRIPT_ID],
			);
		}
	}
}

/**
 * Determines if a player has enough turns to start taking actions
 */
function checkStartConditions(Player $player): void {
	$minTurnsThreshold = rand($player->getMaxTurns() / 2, $player->getMaxTurns());
	if ($player->getTurns() < $minTurnsThreshold && !$player->canFight()) {
		debug('We don\'t have enough turns to bother starting trading, and we are protected: ' . $player->getTurns());
		throw new FinalAction();
	}
}

function sleepNPC(): void {
	usleep(rand(NPC_MIN_SLEEP_TIME, NPC_MAX_SLEEP_TIME)); //Sleep for a random time
}

function tradeGoods(int $goodID, Player $player, Port $port): PlayerPageProcessor {
	$ship = $player->getShip();
	$relations = $player->getRelation($port->getRaceID());

	$transaction = $port->getGoodTransaction($goodID);

	if ($transaction === TransactionType::Buy) {
		debug('Buy Goods');
		$amount = $ship->getEmptyHolds();
	} else {
		debug('Sell Goods');
		$amount = $ship->getCargo($goodID);
	}

	if ($port->getGoodAmount($goodID) < $amount) {
		throw new AbandonTradeRoute('Route is drained');
	}

	$idealPrice = $port->getIdealPrice($goodID, $transaction, $amount, $relations);
	$offeredPrice = $port->getOfferPrice($idealPrice, $relations, $transaction);
	if ($transaction === TransactionType::Buy && $player->getCredits() < $offeredPrice) {
		throw new AbandonTradeRoute('Goods cost ' . $offeredPrice . ', but player has ' . $player->getCredits());
	}

	return new ShopGoodsProcessor(
		goodID: $goodID,
		amount: $amount,
		bargainNumber: 1,
		bargainPrice: $offeredPrice, // take the offered price
	);
}

function dumpCargo(Player $player): PlayerPageProcessor {
	$cargo = $player->getShip()->getCargo();
	debug('Ship Cargo', $cargo);
	foreach ($cargo as $goodID => $amount) {
		if ($amount > 0) {
			return new CargoDumpProcessor($goodID, $amount);
		}
	}
	throw new Exception('Called dumpCargo without any cargo!');
}

function plotToSector(Player $player, int $sectorID): PlayerPageProcessor {
	if ($player->getSectorID() === $sectorID) {
		debug('Already in sector ' . $sectorID);
		// Since we're in the target sector, forget any existing plotted course
		$player->deletePlottedCourse();
		throw new ForwardAction();
	}
	return new PlotCourseConventionalProcessor(from: $player->getSectorID(), to: $sectorID);
}

function plotToSafety(Player $player): PlayerPageProcessor {
	debug('Plotting To Safety');

	// Should we go to a planet instead of Fed?
	if ($player->hasAlliance()) {
		// For now, only go to Sentinel Outpost (i.e. NPC galaxy), but maybe
		// we'll want to land on player-owned planets in the future.
		$planets = array_filter(
			$player->getAlliance()->getPlanets(),
			fn($planet) => $planet->getTypeID() === PlanetType::TYPE_OUTPOST,
		);
		if (count($planets) > 0) {
			// Plot to a random planet
			$planet = array_rand_value($planets);
			try {
				if (plotToNearest($player, $planet->getSector())) {
					throw new ForwardAction();
				}
				throw new FinalAction();
			} catch (PathNotFound) {
				debug('Alliance outpost unreachable');
			}
		}
	}

	if (!$player->canFight()) {
		debug('We are protected, time to switch to another NPC.');
		throw new FinalAction();
	}

	$needToMove = null;
	$raceID = $player->getRaceID();
	if ($player->getSector()->hasX('SafeFed', $player)) {
		$needToMove = false;
	} elseif ($player->canBeProtectedByRace($raceID)) {
		$beacon = Location::getLocation(
			gameID: $player->getGameID(),
			locationTypeID: $raceID + LOCATION_GROUP_RACIAL_BEACONS,
		);
		try {
			$needToMove = plotToNearest($player, $beacon);
		} catch (PathNotFound) {
			debug('Racial Beacon unreachable, trying any safe fed');
		}
	}
	try {
		$needToMove ??= plotToNearest($player, 'SafeFed');
	} catch (PathNotFound $error) {
		debug('Could not plot a course to safety: ' . $error->getMessage());
		throw new FinalAction();
	}

	$ship = $player->getShip();
	if (!$needToMove) {
		if ($ship->hasIllegalGoods()) {
			// Traditional dumping is not allowed in Fed.
			debug('Dumping illegal goods (forced)');
			$ship->removeAllCargo();
			$ship->updateCargo();
		}
		throw new FinalAction();
	}

	if ($ship->hasIllegalGoods()) {
		debug('Dumping illegal goods');
		return dumpCargo($player);
	}

	throw new ForwardAction();
}

/**
 * Sets the player's plotted course to the nearest $realX location.
 *
 * @raises \Smr\Exceptions\PathNotFound
 * @return bool True if location is in another sector, false if in current sector.
 */
function plotToNearest(Player $player, mixed $realX): bool {
	debug('Plotting To: ', $realX); //TODO: Can we make the debug output a bit nicer?

	if ($player->getSector()->hasX($realX, $player)) {
		debug('Already available in sector');
		return false;
	}

	$path = Plotter::findDistanceToX(
		x: $realX,
		sector: $player->getSector(),
		useFirst: true,
		needsToHaveBeenExploredBy: null, // NPCs have full vision
		player: $player,
	);
	$player->setPlottedCourse($path);
	return true;
}

function moveToSector(Player $player, int $targetSector): PlayerPageProcessor {
	debug('Moving from #' . $player->getSectorID() . ' to #' . $targetSector);
	return new SectorMoveProcessor($targetSector, new CurrentSector());
}

/**
 * Roll for ship upgrade (if allowed). Returns true if changed ship.
 */
function checkForShipUpgrade(Player $player): bool {
	// Make sure the ship is up-to-date
	$ship = $player->getShip(forceUpdate: true);

	// Check if this NPC is locked to its current ship
	$db = Database::getInstance();
	$dbResult = $db->select('npc_players', $player->SQLID, ['lock_ship']);
	if ($dbResult->record()->getBoolean('lock_ship')) {
		debug('NPC is locked to ship. Not upgrading.');
		return false;
	}

	// Randomly select which upgrade pathway to choose from
	$upgradeGroups = [
		NpcShipUpgrades::PATHS[$player->getRaceID()],
		NpcShipUpgrades::PATHS[RACE_NEUTRAL],
	];
	// 50% chance to pick from evil/good ships
	if ($player->hasGoodAlignment() && flip_coin()) {
		$upgradeGroups[] = NpcShipUpgrades::PATHS['GOOD'];
	}
	if ($player->hasEvilAlignment() && flip_coin()) {
		$upgradeGroups[] = NpcShipUpgrades::PATHS['EVIL'];
	}
	$upgradeGroup = array_rand_value($upgradeGroups);

	// Select the maximum tier to try upgrading to. Starts at +1 tier, but will
	// randomly trend higher with each week, which will be especially relevant
	// after an NPC is podded in the mid/late-game.
	$currentTier = NpcShipUpgrades::tier($ship->getTypeID());
	$weekNum = (Epoch::time() - $player->getGame()->getStartTime()) / 604800;
	$upgradeTier = min(
		max(array_keys($upgradeGroup)), // max possible tier
		max($currentTier + 1, rand(1, IFloor($weekNum))), // max(next tier, random based on week)
	);

	// Try for each upgrade from the selected upgradeTier down to (currentTier+1).
	// Note that this is an empty range if we are already at the max tier.
	for (; $upgradeTier > $currentTier; $upgradeTier--) {
		// Base chance to upgrade is percent of cost of ship NPC can afford,
		// which decreases for higher ship tier (but returns to the base chance
		// over a number of weeks).
		$upgradeShipID = $upgradeGroup[$upgradeTier];
		$cost = $ship->getCostToUpgrade($upgradeShipID);
		$delayFactor = 1 + max(0, 1.5 * $upgradeTier - $weekNum);
		$baseUpgradeFrac = $player->getCredits() / max($cost, 1); // avoid <=0 denom
		$maxUpgradeFrac = 1 - 0.1 * $upgradeTier; // -10% max chance per tier
		$upgradeFrac = min($maxUpgradeFrac, $baseUpgradeFrac) / $delayFactor;
		$upgradePercent = IRound(100 * $upgradeFrac);
		debug('Chance to upgrade ship to T' . $upgradeTier . ': ' . $upgradePercent . '%');

		if (!flip_coin($upgradePercent)) {
			continue;
		}

		$oldShipName = $ship->getName();
		$balance = $player->getCredits() - $cost;
		$player->setCredits(max(NPC_MINIMUM_RESERVE_CREDITS, $balance));
		$ship->setTypeID($upgradeShipID);
		debug('Upgraded ship: old = ' . $oldShipName . ' (T' . $currentTier . '), new = ' . $ship->getName() . ' (T' . $upgradeTier . ')');
		return true;
	}
	return false;
}

function setupShip(
	Player $player,
	bool $tryUpgrade = true,
	bool $repair = true,
): void {
	$upgradedShip = $tryUpgrade && checkForShipUpgrade($player);

	// Start the NPC with max hardware
	$ship = $player->getShip();
	if ($repair) {
		$ship->setHardwareToMax();
	}

	// Equip the ship with as many lasers as it can hold
	// Conditions help preserve any custom weapons on ship
	if ($upgradedShip || $ship->hasOpenWeaponSlots()) {
		$weaponIDs = [
			WEAPON_TYPE_PLANETARY_PULSE_LASER,
			WEAPON_TYPE_HUGE_PULSE_LASER,
			WEAPON_TYPE_HUGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
			WEAPON_TYPE_LASER,
		];
		$ship->removeAllWeapons();
		while ($ship->hasOpenWeaponSlots() && count($weaponIDs) > 0) {
			$weapon = Weapon::getWeapon(array_shift($weaponIDs));
			$ship->addWeapon($weapon);
		}
	}

	// Enable special hardware
	if ($ship->hasCloak()) {
		$ship->enableCloak();
	}
	if ($ship->hasIllusion()) {
		$illusionShipID = array_rand_value(NpcShipUpgrades::PATHS[$player->getRaceID()]);
		$ship->setIllusion($illusionShipID, rand(8, 25), rand(6, 20));
	}

	// Update player and ship while holding the sector lock.
	$player->update();
	$ship->update();
}

/**
 * @return array<Smr\Routes\MultiplePortRoute>
 */
function findRoutes(Player $player, ?int $galaxyID): array {
	debug('Finding Routes');

	$tradeGoods = [GOODS_NOTHING => false];
	foreach (TradeGood::getAll() as $goodID => $good) {
		if ($player->meetsAlignmentRestriction($good->alignRestriction)) {
			$tradeGoods[$goodID] = true;
		} else {
			$tradeGoods[$goodID] = false;
		}
	}

	// Only allow NPCs to trade at ports of their race and neutral ports
	$tradeRaces = [];
	foreach (Race::getAllIDs() as $raceID) {
		$tradeRaces[$raceID] = false;
	}
	$tradeRaces[$player->getRaceID()] = true;
	$tradeRaces[RACE_NEUTRAL] = true;

	// Select galaxies to look for trade routes in
	$allGalaxies = $player->getGame()->getGalaxies();
	$galaxies = [];
	if ($galaxyID !== null) {
		// Trade only in specified galaxy
		$galaxies[] = $allGalaxies[$galaxyID];
	} else {
		// Trade in all Racial/Neutral galaxies up until the first Planet galaxy
		foreach ($allGalaxies as $galaxy) {
			if ($galaxy->getGalaxyType() === Galaxy::TYPE_PLANET) {
				break;
			}
			$galaxies[] = $galaxy;
		}
		// Fallback to current galaxy in case this has selected no galaxies
		if (count($galaxies) === 0) {
			$galaxies[] = $player->getSector()->getGalaxy();
		}
	}

	// Determine the trade area (start of first galaxy to end of last)
	$startSectorID = array_first($galaxies)->getStartSector();
	$endSectorID = array_last($galaxies)->getEndSector();

	$maxNumberOfPorts = 2;
	$routesForPort = -1;
	$numberOfRoutes = 100; // should this scale with size of search area?
	$maxDistance = 15;

	$db = Database::getInstance();
	$routeCacheKey = [
		'game_id' => $player->getGameID(),
		'max_ports' => $maxNumberOfPorts,
		'goods_allowed' => $db->escapeObject($tradeGoods),
		'races_allowed' => $db->escapeObject($tradeRaces),
		'start_sector_id' => $startSectorID,
		'end_sector_id' => $endSectorID,
		'routes_for_port' => $routesForPort,
		'max_distance' => $maxDistance,
	];
	$dbResult = $db->select('route_cache', $routeCacheKey, ['routes']);
	if ($dbResult->hasRecord()) {
		$routes = $dbResult->record()->getObject('routes', true);
		if (!Type::array(valueType: Type::object(MultiplePortRoute::class))->accepts($routes)) {
			throw new Exception('Invalid cached routes.');
		}
		debug('Using Cached Routes: #' . count($routes));
		return $routes;
	}

	debug('Generating Routes');
	$ports = [];
	foreach ($galaxies as $galaxy) {
		$ports += $galaxy->getPorts(); // Merge arrays
	}

	$distances = Plotter::calculatePortToPortDistances($ports, $tradeRaces, $maxDistance, $startSectorID, $endSectorID);

	$allRoutes = RouteGenerator::generateMultiPortRoutes($maxNumberOfPorts, $ports, $tradeGoods, $tradeRaces, $distances, $routesForPort, $numberOfRoutes);

	unset($distances);

	// Flatten to a list of routes (i.e. no grouping by profit)
	$routesMerged = array_merge(...array_values($allRoutes[RouteGenerator::MONEY_ROUTE]));

	Port::clearCache();
	Sector::clearCache();

	if (count($routesMerged) === 0) {
		debug('Could not find any routes! Try another NPC.');
		throw new FinalAction();
	}

	// Replace in case another NPC inserted this key while we computed routes.
	$db->replace('route_cache', [
		...$routeCacheKey,
		'routes' => $db->escapeObject($routesMerged, true),
	]);
	debug('Found Routes: #' . count($routesMerged));
	return $routesMerged;
}
