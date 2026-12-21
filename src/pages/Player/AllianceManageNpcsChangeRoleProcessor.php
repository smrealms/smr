<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Npc\NpcRaiders;
use Smr\Npc\NpcType;
use Smr\NpcLock;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;
use Smr\Request;

class AllianceManageNpcsChangeRoleProcessor extends PlayerPageProcessor {

	public function __construct(
		private readonly int $npcPlayerID,
	) {}

	#[Override]
	public function build(Player $player): never {
		$type = NpcType::from(Request::get('npc_type'));
		$gotLock = NpcLock::withLock($this->npcPlayerID, function() use ($player, $type): void {
			$npc = Player::getPlayer($this->npcPlayerID, forceUpdate: true);
			if (!$npc->sameAlliance($player)) {
				create_error('You cannot manage this NPC.');
			}

			Database::getInstance()->update('npc_players', ['npc_type' => $type->value], $npc->SQLID);
			NpcRaiders::syncOpResponses($npc->getAlliance());
		});
		if (!$gotLock) {
			create_error('NPC is busy. Please try again later.');
		}

		new AllianceManageNpcsChangeOrders($this->npcPlayerID)->go();
	}

}
