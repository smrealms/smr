<?php declare(strict_types=1);

namespace Smr\Pages\Account;

use Override;
use Smr\Account;
use Smr\Alliance;
use Smr\BountyType;
use Smr\Page\AccountPage;
use Smr\Pages\Shared\PreviousGameAllianceListRenderer;
use Smr\Template;

class PreviousGameAllianceDetail extends AccountPage {

	public function __construct(
		private readonly int $gameID,
		private readonly int $allianceID,
	) {}

	#[Override]
	public function build(Account $account, Template $template): void {
		$gameID = $this->gameID;
		$allianceID = $this->allianceID;

		$alliance = Alliance::getAlliance($allianceID, $gameID);

		$template->pageTopic = 'Alliance Roster: ' . $alliance->getAllianceDisplayName(false, true);

		// Offer a back button
		$page = new GameStats($gameID);

		$players = [];
		foreach ($alliance->getMembers(includeNpc: true) as $player) {
			$players[] = [
				'leader' => $player->isAllianceLeader() ? '*' : '',
				'bold' => $player->getAccountID() === $account->getAccountID() ? 'class="bold"' : '',
				'player_name' => $player->getDisplayName(),
				'experience' => $player->getExperience(),
				'alignment' => $player->getAlignment(),
				'race' => $player->getRaceName(),
				'kills' => $player->getKills(),
				'deaths' => $player->getDeaths(),
				'bounty' => $player->getActiveBounty(BountyType::UG)->getCredits() + $player->getActiveBounty(BountyType::HQ)->getCredits(),
			];
		}

		$template->pageRenderer = fn() => PreviousGameAllianceListRenderer::render(
			BackHREF: $page->href(),
			Players: $players,
		);
	}

}
