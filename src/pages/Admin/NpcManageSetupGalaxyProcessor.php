<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Override;
use Smr\Account;
use Smr\Alliance;
use Smr\Combat\Weapon\Weapon;
use Smr\Database;
use Smr\EnhancedWeaponEvent;
use Smr\Force;
use Smr\Galaxy;
use Smr\Npc\NpcShipUpgrades;
use Smr\Page\AccountPageProcessor;
use Smr\PlanetTypes\PlanetTypeID;
use Smr\Request;

class NpcManageSetupGalaxyProcessor extends AccountPageProcessor {

	public function __construct(
		private readonly int $selectedGameID,
	) {}

	#[Override]
	public function build(Account $account): never {
		$galaxyID = Request::getInt('galaxy_id');
		$allianceID = Request::getInt('alliance_id');
		$raidBoss = Request::has('raid_boss');

		$galaxy = Galaxy::getGalaxy($this->selectedGameID, $galaxyID);
		$alliance = Alliance::getAlliance($allianceID, $this->selectedGameID);

		// Add forces to all non-Location/non-warp sectors for each member
		Force::getGalaxyForces($this->selectedGameID, $galaxyID); // populate cache (in case forces exist already)
		$expireTime = $alliance->getGame()->getEndTime(); // expire time only updates when forces are fired on (not bumped)
		// Note, this is very slow compared to doing all insertions in a single query.
		// However, that command would not be verifiable without some additional API
		// for multiple insertions.
		foreach ($alliance->getMembers(includeNpc: true) as $player) {
			foreach ($galaxy->getSectors() as $sector) {
				if ($sector->hasWarp()) {
					continue;
				}
				$force = Force::getForce(
					gameID: $this->selectedGameID,
					sectorID: $sector->getSectorID(),
					ownerPlayerID: $player->getPlayerID(),
				);
				$force->setForcesToMax();
				$force->setExpire($expireTime);
			}
		}
		Force::saveForces();

		// Claim an unowned Sentinel Outpost for the leader, or create one in a random sector.
		$planet = array_find(
			$galaxy->getPlanets(),
			fn($planet) => $planet->getTypeID() === PlanetTypeID::Outpost && !$planet->hasOwner(),
		);
		if ($planet === null) {
			$sectors = array_filter($galaxy->getSectors(), fn($sector) => !$sector->hasPlanet());
			$planetSector = array_rand_value($sectors);
			$planet = $planetSector->createPlanet(PlanetTypeID::Outpost, inhabitableTime: 0);
		} else {
			$planet->setInhabitableTime(0);
		}
		$planet->setOwnerPlayerID($alliance->getLeaderPlayerID());
		$planet->setName($alliance->getAllianceName() . ' Stronghold');
		$planet->setBuildingsToMax();
		$planet->setDefensesToMax();
		$weapons = [
			Weapon::getWeapon(WEAPON_TYPE_LARGE_PULSE_LASER),
			Weapon::getWeapon(WEAPON_TYPE_LARGE_PULSE_LASER),
			Weapon::getWeapon(WEAPON_TYPE_LARGE_PULSE_LASER),
			Weapon::getWeapon(WEAPON_TYPE_LARGE_PULSE_LASER),
			Weapon::getWeapon(WEAPON_TYPE_HUGE_PULSE_LASER),
			Weapon::getWeapon(WEAPON_TYPE_HUGE_PULSE_LASER),
			Weapon::getWeapon(WEAPON_TYPE_HUGE_PULSE_LASER),
			Weapon::getWeapon(WEAPON_TYPE_PLANETARY_PULSE_LASER),
			Weapon::getWeapon(WEAPON_TYPE_PLANETARY_PULSE_LASER),
			Weapon::getWeapon(WEAPON_TYPE_HELL_BLASTER),
		];
		foreach ($weapons as $orderID => $weapon) {
			// 35% chance of no bonus
			[$bonusAccuracy, $bonusDamage] = EnhancedWeaponEvent::rollBonuses(
				accuracy: 25,
				damage: 25,
				both: 15,
			);
			$weapon->setBonusAccuracy($bonusAccuracy);
			$weapon->setBonusDamage($bonusDamage);

			$planet->addMountedWeapon($weapon, $orderID);
		}
		$planet->update();

		// Set up Raid Boss with an alignment-specific ship and a Hell Blaster.
		if ($raidBoss) {
			$leader = $alliance->getLeader();
			$ship = $leader->getShip();
			$ship->setTypeID($leader->getAlignment() < 0 ? SHIP_TYPE_DEMONICA : SHIP_TYPE_SLAYER);
			NpcShipUpgrades::equipWeapons($ship, WEAPON_TYPE_HELL_BLASTER);

			// Lock ship so we don't switch back to a starter ship
			$db = Database::getInstance();
			$db->update(
				'npc_players',
				['lock_ship' => $db->escapeBoolean(true)],
				$leader->SQLID,
			);

			// Move leader to their planet since they may currently be in Fed
			$leader->setSectorID($planet->getSectorID());
			$leader->setLandedOnPlanet(true);

			$ship->update();
			$leader->update();
		}

		$message = '<span class="green">SUCCESS: </span> Set up galaxy ' . $galaxy->getDisplayName() . ' for alliance ' . $alliance->getAllianceDisplayName();
		new NpcManage($this->selectedGameID, $message)->go();
	}

}
