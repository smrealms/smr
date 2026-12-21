<?php declare(strict_types=1);

namespace Smr\Pages\Player\Council;

use Override;
use Smr\Database;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Race;
use Smr\Template;

class Embassy extends PlayerPage {

	use ReusableTrait;
	#[Override]
	public function build(Player $player, Template $template): void {
		$db = Database::getInstance();

		if (!$player->isPresident()) {
			create_error('Only the president can view the embassy.');
		}

		$template->pageTopic = 'Ruling Council Of ' . $player->getRaceName();

		Menu::council($player->getRaceID());

		$voteRaces = [];
		foreach (Race::getPlayableIDs() as $raceID) {
			if ($raceID === $player->getRaceID()) {
				continue;
			}
			$dbResult = $db->select('race_has_voting', [
				'game_id' => $player->getGameID(),
				'race_id_1' => $player->getRaceID(),
				'race_id_2' => $raceID,
			]);
			if ($dbResult->hasRecord()) {
				continue;
			}
			$voteRaces[$raceID] = new EmbassyProcessor($raceID);
		}

		$template->pageRenderer = fn() => EmbassyRenderer::render(
			VoteRacePages: $voteRaces,
			ThisPlayer: $player,
		);
	}

}
