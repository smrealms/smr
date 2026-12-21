<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Override;
use Smr\Account;
use Smr\Alliance;
use Smr\Database;
use Smr\Exceptions\AllianceNotFound;
use Smr\Game;
use Smr\Page\AccountPageProcessor;
use Smr\Player;
use Smr\Request;

class NpcManageProcessor extends AccountPageProcessor {

	public function __construct(
		private readonly int $selectedGameID,
		private readonly int $accountID,
	) {}

	#[Override]
	public function build(Account $account): never {
		$db = Database::getInstance();

		// Create a new NPC player in a selected game
		$accountID = $this->accountID;
		$gameID = $this->selectedGameID;
		$playerName = Request::get('player_name');
		$raceID = Request::getInt('race_id');
		$npcPlayer = Player::createPlayer(
			accountID: $accountID,
			gameID: $gameID,
			playerName: $playerName,
			raceID: $raceID,
			isNewbie: false,
			npc: true,
		);

		$db->insert('npc_players', [
			...$npcPlayer->SQLID,
			'game_id' => $npcPlayer->getGameID(),
		]);

		$shipTypeID = Request::getInt('player_ship');
		if ($shipTypeID === -1) {
			$npcPlayer->getShip()->giveStarterShip();
		} else {
			$npcPlayer->getShip()->setTypeID($shipTypeID);
		}
		$npcPlayer->getShip()->setHardwareToMax();
		$npcPlayer->giveStartingTurns();
		$npcPlayer->setCredits(Game::getGame($gameID)->getStartingCredits());

		// Prevent them from triggering the newbie warning page
		$npcPlayer->setNewbieWarning(false);

		// Give a random alignment
		$npcPlayer->setAlignment(rand(-300, 300));

		$allianceName = Request::get('player_alliance');
		if ($allianceName === NPC_FOR_HIRE_ALLIANCE_NAME) {
			// For-hire NPCs must start out deactivated
			$db->update(
				'npc_players',
				['active' => $db->escapeBoolean(false)],
				$npcPlayer->SQLID,
			);
			$allowReserved = true;
			$allianceDescription = 'Traders for hire.';
		} else {
			$allowReserved = false;
			$allianceDescription = '';
		}
		try {
			$alliance = Alliance::getAllianceByName($allianceName, $gameID);
		} catch (AllianceNotFound) {
			$alliance = Alliance::createAlliance($gameID, $allianceName, $allowReserved);
			$alliance->setAllianceDescription($allianceDescription);
			$alliance->createDefaultRoles();
		}
		if (!$alliance->hasLeader()) {
			$alliance->setLeaderPlayerID($npcPlayer->getPlayerID());
		}
		$npcPlayer->joinAlliance($alliance->getAllianceID());

		// Update because we may not have a lock
		$alliance->update();
		$npcPlayer->update();
		$npcPlayer->getShip()->update();

		new NpcManage($this->selectedGameID)->go();
	}

}
