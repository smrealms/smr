<?php declare(strict_types=1);

namespace Smr\Npc;

use Smr\Combat\Weapon\Weapon;
use Smr\Player;
use Smr\Ship;
use Smr\ShipType;

final class NpcShipUpgrades {

	public const array PATHS = [
		// Racial pathways
		RACE_NEUTRAL => [
			SHIP_TYPE_CELESTIAL_TRADER,
			SHIP_TYPE_MERCHANT_VESSEL,
			SHIP_TYPE_FREIGHTER,
			SHIP_TYPE_PLANETARY_FREIGHTER,
			SHIP_TYPE_PLANETARY_SUPER_FREIGHTER,
		],
		RACE_ALSKANT => [
			SHIP_TYPE_SMALL_TIMER,
			SHIP_TYPE_TRIP_MAKER,
			SHIP_TYPE_DEAL_MAKER,
			SHIP_TYPE_DEEP_SPACER,
			SHIP_TYPE_TRADE_MASTER,
		],
		RACE_CREONTI => [
			SHIP_TYPE_MEDIUM_CARGO_HULK,
			SHIP_TYPE_LEVIATHAN,
			SHIP_TYPE_GOLIATH,
			SHIP_TYPE_JUGGERNAUT,
			SHIP_TYPE_DEVASTATOR,
		],
		RACE_HUMAN => [
			SHIP_TYPE_LIGHT_FREIGHTER,
			SHIP_TYPE_RENAISSANCE,
			SHIP_TYPE_AMBASSADOR,
			SHIP_TYPE_BORDER_CRUISER,
			SHIP_TYPE_DESTROYER,
		],
		RACE_IKTHORNE => [
			SHIP_TYPE_TINY_DELIGHT,
			SHIP_TYPE_PROTO_CARRIER,
			SHIP_TYPE_FAVOURED_OFFSPRING,
			SHIP_TYPE_ADVANCED_CARRIER,
			SHIP_TYPE_MOTHER_SHIP,
		],
		RACE_SALVENE => [
			SHIP_TYPE_HATCHLINGS_DUE,
			SHIP_TYPE_DRUDGE,
			SHIP_TYPE_PREDATOR,
			SHIP_TYPE_RAVAGER,
			SHIP_TYPE_EATER_OF_SOULS,
		],
		RACE_THEVIAN => [
			SHIP_TYPE_SWIFT_VENTURE,
			SHIP_TYPE_EXPEDITER,
			SHIP_TYPE_BOUNTY_HUNTER,
			SHIP_TYPE_CARAPACE,
			SHIP_TYPE_ASSAULT_CRAFT,
		],
		RACE_WQHUMAN => [
			SHIP_TYPE_SLIP_FREIGHTER,
			SHIP_TYPE_RESISTANCE,
			SHIP_TYPE_ROGUE,
			SHIP_TYPE_BLOCKADE_RUNNER,
			SHIP_TYPE_DARK_MIRAGE,
		],
		RACE_NIJARIN => [
			SHIP_TYPE_REDEEMER,
			SHIP_TYPE_RETALIATION,
			SHIP_TYPE_VENGEANCE,
			SHIP_TYPE_VINDICATOR,
			SHIP_TYPE_FURY,
		],
		// Alignment pathways
		'GOOD' => [
			SHIP_TYPE_GALACTIC_SEMI,
			SHIP_TYPE_LIGHT_COURIER_VESSEL,
			SHIP_TYPE_ADVANCED_COURIER_VESSEL,
			SHIP_TYPE_FEDERAL_DISCOVERY,
			SHIP_TYPE_FEDERAL_WARRANT,
			SHIP_TYPE_FEDERAL_ULTIMATUM,
		],
		'EVIL' => [
			SHIP_TYPE_GALACTIC_SEMI,
			SHIP_TYPE_CELESTIAL_MERCENARY,
			SHIP_TYPE_STELLAR_FREIGHTER,
			SHIP_TYPE_THIEF,
			SHIP_TYPE_ASSASSIN,
			SHIP_TYPE_DEATH_CRUISER,
		],
	];

	/**
	 * Replace the ship's weapons with the standard laser loadout.
	 * If firstWeaponID is provided, prepend that weapon to the loadout before
	 * filling the remaining hardpoints with lasers in their usual order.
	 */
	public static function equipWeapons(Ship $ship, ?int $firstWeaponID = null): void {
		$weaponIDs = [
			WEAPON_TYPE_PLANETARY_PULSE_LASER,
			WEAPON_TYPE_HUGE_PULSE_LASER,
			WEAPON_TYPE_HUGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
			WEAPON_TYPE_LARGE_PULSE_LASER,
			WEAPON_TYPE_LASER,
		];
		if ($firstWeaponID !== null) {
			array_unshift($weaponIDs, $firstWeaponID);
		}
		$ship->removeAllWeapons();
		while ($ship->hasOpenWeaponSlots() && count($weaponIDs) > 0) {
			$ship->addWeapon(Weapon::getWeapon(array_shift($weaponIDs)));
		}
	}

	public static function tier(int $shipTypeID): int {
		// Determine current ship tier
		foreach (self::PATHS as $upgradeGroup) {
			foreach ($upgradeGroup as $tier => $upgradeShipID) {
				if ($shipTypeID === $upgradeShipID) {
					return $tier;
				}
			}
		}
		// Ship is not in a valid upgrade path; this will upgrade to tier 0
		return -1;
	}

	/**
	 * @return array<int, ShipType>
	 */
	public static function available(Player $npc): array {
		$groups = [$npc->getRaceID(), RACE_NEUTRAL];
		if ($npc->hasGoodAlignment()) {
			$groups[] = 'GOOD';
		}
		if ($npc->hasEvilAlignment()) {
			$groups[] = 'EVIL';
		}

		$currentShipTypeID = $npc->getShip()->getTypeID();
		$currentTier = self::tier($currentShipTypeID);
		$game = $npc->getGame();
		$ships = [];
		foreach ($groups as $group) {
			foreach (self::PATHS[$group] as $tier => $shipTypeID) {
				if ($tier < $currentTier || $shipTypeID === $currentShipTypeID) {
					continue;
				}
				$shipType = ShipType::get($shipTypeID);
				if (!$shipType->isLockedForPurchase($game)) {
					$ships[$shipTypeID] = $shipType;
				}
			}
		}
		return $ships;
	}

}
