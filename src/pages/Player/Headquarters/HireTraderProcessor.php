<?php declare(strict_types=1);

namespace Smr\Pages\Player\Headquarters;

use Override;
use Smr\Database;
use Smr\Npc\NpcRaiders;
use Smr\Npc\NpcType;
use Smr\NpcLock;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

class HireTraderProcessor extends PlayerPageProcessor {

	public function __construct(
		private readonly int $locationID,
		private readonly int $npcPlayerID,
		private readonly int $hireCost,
	) {}

	#[Override]
	public function build(Player $player): never {
		// Pay the hiring fee
		if ($player->getCredits() < $this->hireCost) {
			create_error('You do not have enough credits to hire this trader!');
		}
		$player->decreaseCredits($this->hireCost);

		$gotLock = NpcLock::withLock($this->npcPlayerID, function() use ($player) {
			$npc = Player::getPlayer($this->npcPlayerID, forceUpdate: true);

			// Make sure the NPC is still in the NPC for-hire alliance.
			$npcAlliance = $npc->getAlliance();
			if ($npcAlliance->getAllianceName() !== NPC_FOR_HIRE_ALLIANCE_NAME) {
				create_error('This NPC is no longer available for hire.');
			}

			// If last NPC in the NPC alliance, "disband" it.
			if ($npcAlliance->getNumMembers() === 1) {
				$npcAlliance->setLeaderPlayerID(0);
				$npcAlliance->update();
			}

			// Leave NPC alliance and join player's alliance
			$npc->leaveAlliance();
			$npc->joinAlliance($player->getAllianceID());
			$npc->update(); // make sure Alliance::getMembers is accurate

			// Enable NPC
			$db = Database::getInstance();
			$db->update(
				'npc_players',
				[
					'active' => $db->escapeBoolean(true),
					'npc_type' => NpcType::Trader->value,
				],
				$npc->SQLID,
			);
			NpcRaiders::syncOpResponses($npc->getAlliance());
		});
		if (!$gotLock) {
			// Tried to hire the NPC at the same time as another player.
			create_error('This NPC is no longer available for hire.');
		}

		new HireTrader($this->locationID)->go();
	}

}
