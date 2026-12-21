<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Npc\NpcShipUpgrades;
use Smr\NpcLock;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;
use Smr\Request;

class AllianceManageNpcsChangeShipProcessor extends PlayerPageProcessor {

	public function __construct(
		private readonly int $npcPlayerID,
		private readonly int $previousShipID,
	) {}

	#[Override]
	public function build(Player $player): never {
		$shipTypeID = Request::getInt('ship_type_id');
		$gotLock = NpcLock::withLock($this->npcPlayerID, function() use ($player, $shipTypeID): void {
			$npc = Player::getPlayer($this->npcPlayerID, forceUpdate: true);
			if (!$npc->sameAlliance($player)) {
				create_error('You cannot manage this NPC.');
			}

			$npcShip = $npc->getShip(forceUpdate: true);
			$choice = NpcShipUpgrades::available($npc)[$shipTypeID] ?? null;
			if ($npcShip->getTypeID() !== $this->previousShipID || $choice === null) {
				create_error('The selected upgrade is no longer available.');
			}
			$cost = $choice->getCost();
			if ($player->getCredits() < $cost) {
				create_error('You do not have enough credits to buy this ship.');
			}

			$player->decreaseCredits($cost);
			$player->update();
			$npcShip->setTypeID($shipTypeID);
			$npcShip->setHardwareToMax();
			$npcShip->update();
			$db = Database::getInstance();
			$db->update('npc_players', ['lock_ship' => $db->escapeBoolean(true)], $npc->SQLID);
		});
		if (!$gotLock) {
			create_error('NPC is busy. Please try again later.');
		}

		new AllianceManageNpcsChangeOrders($this->npcPlayerID)->go();
	}

}
