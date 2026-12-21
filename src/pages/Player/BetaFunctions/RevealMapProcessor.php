<?php declare(strict_types=1);

namespace Smr\Pages\Player\BetaFunctions;

use Override;
use Smr\Database;
use Smr\Player;
use Smr\Port;

class RevealMapProcessor extends BetaFunctionsPageProcessor {

	#[Override]
	public function buildBetaFunctionsProcessor(Player $player): void {
		$playerID = $player->getPlayerID();
		$game_id = $player->getGameID();
		// delete all entries from the player_visited_sector/port table
		$db = Database::getInstance();
		$db->delete('player_visited_sector', $player->SQLID);

		// add port infos
		$dbResult = $db->select('port', ['game_id' => $game_id]);
		foreach ($dbResult->records() as $dbRecord) {
			$port = Port::getPort($game_id, $dbRecord->getInt('sector_id'), false, $dbRecord);
			$port->addCachePort($playerID);
		}
	}

}
