<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Menu;
use Smr\Npc\NpcShipUpgrades;
use Smr\Npc\NpcType;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class AllianceManageNpcsChangeOrders extends PlayerPage {

	public function __construct(
		private readonly int $npcPlayerID,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$npc = Player::getPlayer($this->npcPlayerID);
		$alliance = $player->getAlliance();
		$template->pageTopic = $alliance->getAllianceDisplayName(false, true);
		Menu::alliance($alliance->getAllianceID());

		$ship = $npc->getShip();
		$settings = Database::getInstance()->select('npc_players', $npc->SQLID, ['npc_type'])->record();
		$template->pageRenderer = fn() => AllianceManageNpcsChangeOrdersRenderer::render(
			NpcName: $npc->getDisplayName(),
			Type: NpcType::from($settings->getString('npc_type')),
			ShipName: $ship->getName(),
			Ships: NpcShipUpgrades::available($npc),
			RoleHREF: new AllianceManageNpcsChangeRoleProcessor($this->npcPlayerID)->href(),
			ShipHREF: new AllianceManageNpcsChangeShipProcessor(
				npcPlayerID: $this->npcPlayerID,
				previousShipID: $ship->getTypeID(),
			)->href(),
			BackHREF: new AllianceManageNpcs()->href(),
		);
	}

}
