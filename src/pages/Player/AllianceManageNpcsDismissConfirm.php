<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class AllianceManageNpcsDismissConfirm extends PlayerPage {

	public function __construct(
		private readonly int $npcPlayerID,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$npc = Player::getPlayer($this->npcPlayerID);
		$alliance = $player->getAlliance();
		$template->pageTopic = $alliance->getAllianceDisplayName(false, true);
		Menu::alliance($alliance->getAllianceID());

		$template->pageRenderer = fn() => AllianceManageNpcsDismissConfirmRenderer::render(
			NpcName: $npc->getDisplayName(),
			DismissHREF: new AllianceManageNpcsDismissProcessor($this->npcPlayerID)->href(),
			CancelHREF: new AllianceManageNpcs()->href(),
		);
	}

}
