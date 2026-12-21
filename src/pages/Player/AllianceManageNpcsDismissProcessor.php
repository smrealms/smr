<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Alliance;
use Smr\Database;
use Smr\Npc\NpcRaiders;
use Smr\Npc\NpcType;
use Smr\NpcLock;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

class AllianceManageNpcsDismissProcessor extends PlayerPageProcessor {

	public function __construct(
		private readonly int $npcPlayerID,
	) {}

	#[Override]
	public function build(Player $player): never {
		$gotLock = NpcLock::withLock($this->npcPlayerID, function() use ($player) {
			$npc = Player::getPlayer($this->npcPlayerID, forceUpdate: true);
			if (!$npc->sameAlliance($player)) {
				create_error('You cannot dismiss an NPC that is not in your alliance!');
			}
			self::dismissNpc($npc, $player);
		});
		if (!$gotLock) {
			// Dismissing an NPC while working could lead to abuse, so forbid it.
			create_error('You cannot dismiss an NPC while it is on the job! Wait for it to finish working.');
		}

		new AllianceManageNpcs()->go();
	}

	public static function dismissNpc(Player $npc, Player $kickedBy): void {
		// Return to NPC-For-Hire alliance and deactive.
		$leavingAlliance = $npc->getAlliance();
		$npc->leaveAlliance($kickedBy);
		$npcAlliance = Alliance::getAllianceByName(NPC_FOR_HIRE_ALLIANCE_NAME, $npc->getGameID());
		$npc->joinAlliance($npcAlliance->getAllianceID());
		$npc->update();
		if (!$npcAlliance->hasLeader()) {
			$npcAlliance->setLeaderPlayerID($npc->getPlayerID());
			$npcAlliance->update();
		}
		$db = Database::getInstance();
		$db->update(
			'npc_players',
			[
				'active' => $db->escapeBoolean(false),
				'lock_ship' => $db->escapeBoolean(false),
				'npc_type' => NpcType::Trader->value,
			],
			$npc->SQLID,
		);
		NpcRaiders::syncOpResponses($leavingAlliance);
	}

}
