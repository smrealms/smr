<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Exception;
use Override;
use Smr\Game;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;
use Smr\Request;

class AllianceRemoveMemberProcessor extends PlayerPageProcessor {

	#[Override]
	public function build(Player $player): never {
		$playerIDs = Request::getIntArray('player_id', []);

		if (count($playerIDs) === 0) {
			create_error('You have to choose someone to remove them!');
		}

		if (in_array($player->getAlliance()->getLeaderPlayerID(), $playerIDs, true)) {
			create_error('You can\'t kick the leader!');
		}

		if (in_array($player->getPlayerID(), $playerIDs, true)) {
			create_error('You can\'t kick yourself!');
		}

		foreach ($playerIDs as $playerID) {
			$currPlayer = Player::getPlayer($playerID);
			if (!$player->sameAlliance($currPlayer)) {
				throw new Exception('Cannot kick someone from another alliance!');
			}
			$currPlayer->leaveAlliance($player);

			// In Draft games, banish the player to sector 1
			if ($player->getGame()->isGameType(Game::GAME_TYPE_DRAFT)) {
				$currPlayer->setSectorID(1);
				$currPlayer->setNewbieTurns(max(1, $currPlayer->getNewbieTurns()));
				$currPlayer->setLandedOnPlanet(false);
			}

			$currPlayer->update(); // we need better locking here
		}

		new AllianceRoster()->go();
	}

}
