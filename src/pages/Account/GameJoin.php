<?php declare(strict_types=1);

namespace Smr\Pages\Account;

use Override;
use Smr\Account;
use Smr\Database;
use Smr\Epoch;
use Smr\Game;
use Smr\Page\AccountPage;
use Smr\Race;
use Smr\RaceDetails;
use Smr\Template;

class GameJoin extends AccountPage {

	public function __construct(
		private readonly int $gameID,
	) {}

	#[Override]
	public function build(Account $account, Template $template): void {
		$game = Game::getGame($this->gameID);

		// Don't allow vets to join Newbie games
		if ($game->isGameType(Game::GAME_TYPE_NEWBIE) && $account->isVeteran()) {
			create_error('Veteran players are not allowed to join Newbie games!');
		}

		// do we need credits for this game?
		if ($game->getCreditsNeeded() > 0) {
			// do we have enough
			if ($account->getTotalSmrCredits() < $game->getCreditsNeeded()) {
				create_error('Sorry you do not have enough SMR Credits to play this game.<br />To get SMR credits you need to donate to SMR.');
			}
		}

		// is the game already full?
		if ($game->getTotalPlayers() >= $game->getMaxPlayers()) {
			create_error('The maximum number of players in that game is reached!');
		}

		if ($game->hasEnded()) {
			create_error('You want to join a game that is already over?');
		}

		$races = [];
		$db = Database::getInstance();
		foreach ($game->getPlayableRaceIDs() as $raceID) {
			// get number of traders in game
			$numOfRace = $db->count('player', [
				'race_id' => $raceID,
				'game_id' => $this->gameID,
			]);

			$races[$raceID] = [
				'Name' => Race::getName($raceID),
				'ShortDescription' => RaceDetails::getShortDescription($raceID),
				'LongDescription' => RaceDetails::getLongDescription($raceID),
				'NumberOfPlayers' => $numOfRace,
				'Selected' => false,
			];
		}
		if (count($races) === 0) {
			create_error('This game has no races assigned yet!');
		}

		$template->pageTopic = 'Join Game: ' . $game->getDisplayName();

		if (Epoch::time() >= $game->getJoinTime()) {
			$joinGameFormHref = new GameJoinProcessor($this->gameID)->href();
		} else {
			$joinGameFormHref = null;
		}

		// Pick an initial race to display (prefer *not* Alskant)
		do {
			$raceKey = array_rand($races);
		} while ($raceKey === RACE_ALSKANT && count($races) > 1);
		$races[$raceKey]['Selected'] = true;

		// This instructs EndingJavascript.inc.php to include the javascript to display
		// the Plotly.js radar charts.
		$template->addRaceRadarChartJS = $raceKey;

		$template->pageRenderer = fn() => GameJoinRenderer::render(
			Game: $game,
			JoinGameFormHref: $joinGameFormHref,
			SelectedRaceID: $raceKey,
			Races: $races,
			ThisAccount: $account,
		);
	}

}
