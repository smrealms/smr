<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Epoch;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Template;

class AllianceRemoveMember extends PlayerPage {

	use ReusableTrait;

	#[Override]
	public function build(Player $player, Template $template): void {
		$account = $player->getAccount();
		$alliance = $player->getAlliance();

		$template->pageTopic = $alliance->getAllianceDisplayName(false, true);
		Menu::alliance($alliance->getAllianceID());

		// Get alliance members sorted by most active first
		$alliancePlayers = $alliance->getMembers(includeNpc: false);
		uasort($alliancePlayers, fn($a, $b) => $b->getLastCPLAction() <=> $a->getLastCPLAction());

		$members = [];
		foreach ($alliancePlayers as $alliancePlayer) {
			// You can't remove yourself from the alliance
			if ($alliancePlayer->equals($player)) {
				continue;
			}
			// get the amount of time since last_active
			$lastActive = $alliancePlayer->getLastCPLAction();
			$diff = 864000 + max(-864000, $lastActive - Epoch::time());
			$lastActiveDate = get_colored_text_range($diff, 864000, date($account->getDateTimeFormat(), $lastActive));

			$members[] = [
				'last_active' => $lastActiveDate,
				'display_name' => $alliancePlayer->getDisplayName(),
				'player_id' => $alliancePlayer->getPlayerID(),
			];
		}
		$template->pageRenderer = fn() => AllianceRemoveMemberRenderer::render(
			Members: $members,
			BanishHREF: new AllianceRemoveMemberProcessor()->href(),
		);
	}

}
