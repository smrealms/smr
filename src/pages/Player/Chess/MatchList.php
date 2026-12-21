<?php declare(strict_types=1);

namespace Smr\Pages\Player\Chess;

use Override;
use Smr\Chess\ChessGame;
use Smr\Database;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Template;

class MatchList extends PlayerPage {

	use ReusableTrait;
	#[Override]
	public function build(Player $player, Template $template): void {
		$chessGames = ChessGame::getOngoingPlayerGames($player);
		$template->pageTopic = 'Casino';

		$playersChallenged = [$player->getPlayerID() => true];
		foreach ($chessGames as $chessGame) {
			$playersChallenged[$chessGame->getWhitePlayerID()] = true;
			$playersChallenged[$chessGame->getBlackPlayerID()] = true;
		}

		$players = [];
		$db = Database::getInstance();
		$dbResult = $db->read('SELECT player_number, player.player_name FROM player JOIN account USING(account_id) WHERE npc = :npc AND validated = :validated AND game_id = :game_id AND player_id NOT IN (:player_ids) ORDER BY player_name', [
			'npc' => $db->escapeBoolean(false),
			'validated' => $db->escapeBoolean(true),
			'game_id' => $db->escapeNumber($player->getGameID()),
			'player_ids' => $db->escapeArray(array_keys($playersChallenged)),
		]);
		foreach ($dbResult->records() as $dbRecord) {
			$players[$dbRecord->getInt('player_number')] = htmlentities($dbRecord->getString('player_name'));
		}

		if (ENABLE_NPCS_CHESS) {
			$npcs = [];
			$dbResult = $db->read('SELECT player_number, player.player_name FROM player WHERE npc = :npc AND game_id = :game_id AND player_id NOT IN (:player_ids) ORDER BY player_name', [
				'npc' => $db->escapeBoolean(true),
				'game_id' => $db->escapeNumber($player->getGameID()),
				'player_ids' => $db->escapeArray(array_keys($playersChallenged)),
			]);
			foreach ($dbResult->records() as $dbRecord) {
				$npcs[$dbRecord->getInt('player_number')] = htmlentities($dbRecord->getString('player_name'));
			}
		} else {
			$npcs = null;
		}

		$template->pageRenderer = fn() => MatchListRenderer::render(
			ChessGames: $chessGames,
			PlayerList: $players,
			NPCList: $npcs,
		);
	}

}
