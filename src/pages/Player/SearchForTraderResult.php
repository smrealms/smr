<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Exceptions\PlayerNotFound;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Pages\Account\NewsReadAdvanced;
use Smr\Pages\Player\Council\ViewCouncil;
use Smr\Player;
use Smr\Request;
use Smr\Template;

class SearchForTraderResult extends PlayerPage {

	use ReusableTrait;
	public function __construct(
		private ?int $playerNumber = null,
		private ?string $playerName = null,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$this->playerNumber ??= Request::getInt('player_number', 0);
		$playerNumber = $this->playerNumber;

		// When clicking on a player name, only the player number is supplied.
		$this->playerName ??= Request::get('player_name', '');
		$player_name = $this->playerName;

		if ($player_name === '' && $playerNumber === 0) {
			create_error('You must specify either a player name or number!');
		}

		$similarPlayers = [];
		if ($playerNumber !== 0) {
			try {
				$resultPlayer = Player::getPlayerByPlayerNumber($playerNumber, $player->getGameID());
			} catch (PlayerNotFound) {
				// No player found, we'll return an empty result
				$resultPlayer = null;
			}
		} else {
			try {
				$resultPlayer = Player::getPlayerByPlayerName($player_name, $player->getGameID());
			} catch (PlayerNotFound) {
				// No exact match, but that's okay
				$resultPlayer = null;
			}

			$db = Database::getInstance();
			$dbResult = $db->read('SELECT * FROM player
						WHERE game_id = :game_id
							AND player_name LIKE :player_name_like
							AND player_name != :player_name
						ORDER BY player_name LIMIT 5', [
				'game_id' => $db->escapeNumber($player->getGameID()),
				'player_name_like' => $db->escapeString('%' . $player_name . '%'),
				'player_name' => $db->escapeString($player_name),
			]);
			foreach ($dbResult->records() as $dbRecord) {
				$similarPlayers[] = Player::getPlayer($dbRecord->getInt('player_id'), dbRecord: $dbRecord);
			}
		}

		/**
		 * @return array{Player: Player, SearchHREF: string, RaceHREF: string, MessageHREF: string, BountyHREF: string, HofHREF: string, NewsHREF: string, JumpHREF?: string}
		 */
		$playerLinks = function(Player $linkPlayer) use ($player): array {
			$result = ['Player' => $linkPlayer];

			$page = new self($linkPlayer->getPlayerNumber());
			$result['SearchHREF'] = $page->href();

			$page = new ViewCouncil($linkPlayer->getRaceID());
			$result['RaceHREF'] = $page->href();

			$page = new MessageSend($linkPlayer->getPlayerID());
			$result['MessageHREF'] = $page->href();

			$page = new BountyView($linkPlayer->getPlayerID());
			$result['BountyHREF'] = $page->href();

			$result['HofHREF'] = $linkPlayer->getPersonalHofHREF();

			$page = new NewsReadAdvanced(
				gameID: $linkPlayer->getGameID(),
				submit: 'player',
				label: $linkPlayer->getPlayerName(),
				playerIDs: [$linkPlayer->getPlayerID()],
			);
			$result['NewsHREF'] = $page->href();

			if ($player->isObserver()) {
				$page = new SectorJumpProcessor($linkPlayer->getSectorID());
				$result['JumpHREF'] = $page->href();
			}

			return $result;
		};

		if ($resultPlayer === null && count($similarPlayers) === 0) {
			new SearchForTrader(emptyResult: true)->go();
		}

		if ($resultPlayer !== null) {
			$resultPlayerLinks = $playerLinks($resultPlayer);
		} else {
			$resultPlayerLinks = null;
		}

		if (count($similarPlayers) > 0) {
			$similarPlayersLinks = [];
			foreach ($similarPlayers as $similarPlayer) {
				$similarPlayersLinks[] = $playerLinks($similarPlayer);
			}
		} else {
			$similarPlayersLinks = null;
		}

		$template->pageTopic = 'Search For Trader Results';

		$template->pageRenderer = fn() => SearchForTraderResultRenderer::render(
			ResultPlayerLinks: $resultPlayerLinks,
			SimilarPlayersLinks: $similarPlayersLinks,
			ThisPlayer: $player,
		);
	}

}
