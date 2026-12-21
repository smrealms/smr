<?php declare(strict_types=1);

namespace Smr\Pages\Player\Rankings;

use Override;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Pages\Shared\PlayerRankingsRenderer;
use Smr\Player;
use Smr\Rankings;
use Smr\Template;

class PlayerDeaths extends PlayerPage {

	use ReusableTrait;

	#[Override]
	public function build(Player $player, Template $template): void {
		$template->pageTopic = 'Death Rankings';

		Menu::rankings(0, 3);

		$rankedStats = Rankings::playerStats('deaths', $player->getGameID());

		// what rank are we?
		$ourRank = Rankings::ourRank($rankedStats, $player->getPlayerID());
		$rankings = Rankings::collectRankings($rankedStats, $player);

		$totalPlayers = count($rankedStats);
		[$minRank, $maxRank] = Rankings::calculateMinMaxRanks($ourRank, $totalPlayers);

		$template->pageRenderer = fn() => PlayerRankingsRenderer::render(
			RankingStat: 'Deaths',
			OurRank: $ourRank,
			Rankings: $rankings,
			FilterRankingsHREF: new self()->href(),
			FilteredRankings: Rankings::collectRankings($rankedStats, $player, $minRank, $maxRank),
			MinRank: $minRank,
			MaxRank: $maxRank,
			TotalRanks: $totalPlayers,
			ThisPlayer: $player,
		);
	}

}
