<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Epoch;
use Smr\Menu;
use Smr\Npc\NpcType;
use Smr\NpcLock;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class AllianceManageNpcs extends PlayerPage {

	#[Override]
	public function build(Player $player, Template $template): void {
		$alliance = $player->getAlliance();

		$template->pageTopic = $alliance->getAllianceDisplayName(false, true);
		Menu::alliance($alliance->getAllianceID());

		$db = Database::getInstance();
		$now = Epoch::time();
		$npcs = [];
		foreach ($alliance->getNpcs() as $npc) {
			$npcPlayerID = $npc->getPlayerID();
			$busy = NpcLock::isLocked($npcPlayerID);
			$dbResult = $db->select('npc_players', $npc->SQLID, ['npc_type']);
			$turns = min($npc->getMaxTurns(), $npc->getTurns() + max(0, $npc->getTurnsGained($now)));
			$npcs[] = [
				'name' => $npc->getDisplayName(),
				'race' => $player->getColouredRaceName($npc->getRaceID(), true),
				'turns' => $turns,
				'lastActive' => format_time($now - $npc->getLastCPLAction(), short: true),
				'type' => NpcType::from($dbResult->record()->getString('npc_type')),
				'shipName' => $npc->getShip()->getName(),
				'actions' => $busy ? null : [
					'dismissHref' => new AllianceManageNpcsDismissConfirm($npcPlayerID)->href(),
					'ordersHref' => new AllianceManageNpcsChangeOrders($npcPlayerID)->href(),
				],
			];
		}

		$template->pageRenderer = fn() => AllianceManageNpcsRenderer::render(
			Npcs: $npcs,
		);
	}

}
