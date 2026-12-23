<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Exception;
use Override;
use Smr\Account;
use Smr\Database;
use Smr\Galaxy;
use Smr\Game;
use Smr\Npc\NpcType;
use Smr\NpcLock;
use Smr\Page\AccountPage;
use Smr\Player;
use Smr\Race;
use Smr\ShipType;
use Smr\Template;

class NpcManage extends AccountPage {

	public function __construct(
		private readonly ?int $selectedGameID = null,
		private readonly ?string $message = null,
	) {}

	#[Override]
	public function build(Account $account, Template $template): void {
		$template->pageTopic = 'Manage NPCs';

		$selectedGameID = $this->selectedGameID;

		$games = [];
		foreach (Game::getActiveGames() as $gameID => $game) {
			if ($selectedGameID === null) {
				$selectedGameID = $gameID;
			}
			$games[] = [
				'Name' => $game->getDisplayName(),
				'ID' => $gameID,
				'Selected' => $gameID === $selectedGameID,
			];
		}
		$selectedGameID ??= 0; // no valid games found

		$npcs = [];
		$db = Database::getInstance();
		$dbResult = $db->select('npc_accounts', orderBy: ['account_id']);
		foreach ($dbResult->records() as $dbRecord) {
			$accountID = $dbRecord->getInt('account_id');

			$page = new NpcManageProcessor(
				selectedGameID: $selectedGameID,
				accountID: $accountID,
			);

			$npcs[$accountID] = [
				'default_player_name' => htmlentities($dbRecord->getString('default_player_name')),
				'default_alliance' => htmlentities($dbRecord->getString('default_alliance_name')),
				'href' => $page->href(),
				'race_id' => RACE_ALSKANT,
				'player' => null,
			];
		}

		// Set the login name for the next NPC to create
		$nextNpcID = count($npcs) + 1;

		// Get a list of all possible ship types for creating NPCs
		// (Note: do this before getting individual NPC ship names as an optimization)
		$shipTypes = ShipType::getAll();

		// Get the existing NPC players for the selected game
		$dbResult = $db->select('npc_players', ['game_id' => $selectedGameID]);
		$npcPlayerSettings = [];
		foreach ($dbResult->records() as $dbRecord) {
			$playerID = $dbRecord->getInt('player_id');
			$npcPlayerSettings[$playerID] = [
				'active' => $dbRecord->getBoolean('active'),
				'working' => NpcLock::isLocked($playerID),
				'lock_ship' => $dbRecord->getBoolean('lock_ship'),
				'type' => NpcType::from($dbRecord->getString('npc_type')),
			];
		}

		$dbResult = $db->select(
			'player',
			['game_id' => $selectedGameID, 'npc' => $db->escapeBoolean(true)],
		);
		$npcPlayers = [];
		foreach ($dbResult->records() as $dbRecord) {
			$npc = Player::getPlayer($dbRecord->getInt('player_id'), dbRecord: $dbRecord);
			$accountID = $npc->getAccountID();
			if (!array_key_exists($accountID, $npcs)) {
				throw new Exception('Found NPC not associated with account!');
			}
			$npcs[$accountID]['href'] = new NpcManageUpdateProcessor(
				playerID: $npc->getPlayerID(),
				gameID: $selectedGameID,
			)->href();
			$npcs[$accountID]['race_id'] = $npc->getRaceID();
			$npcs[$accountID]['player'] = [
				'name' => $npc->getDisplayName(),
				'alliance' => $npc->getAllianceDisplayName(),
				'ship' => ShipType::get($npc->getShipTypeID())->getName(),
				'disable_toggles' => (
					($npc->hasAlliance() && $npc->getAlliance()->isNpcForHire())
					|| $npc->isHiredNPC()
				),
				...$npcPlayerSettings[$npc->getPlayerID()],
			];
			$npcPlayers[] = $npc;
		}

		// Empty rows use the next playable race after the preceding created NPC.
		$raceIDs = Race::getPlayableIDs();
		$defaultRaceID = RACE_ALSKANT;
		foreach ($npcs as $accountID => $row) {
			if ($row['player'] === null) {
				$npcs[$accountID]['race_id'] = $defaultRaceID;
				continue;
			}
			$index = array_search($row['race_id'], $raceIDs, true);
			$defaultRaceID = $index === false ? RACE_ALSKANT : ($raceIDs[$index + 1] ?? RACE_ALSKANT);
		}

		// Get galaxy/alliance options for NPC galaxies
		$npcGalaxyChoices = [];
		if (Game::gameExists($selectedGameID)) {
			foreach (Game::getGame($selectedGameID)->getGalaxies() as $galaxy) {
				if ($galaxy->getGalaxyType() !== Galaxy::TYPE_RACIAL) {
					$npcGalaxyChoices[] = $galaxy;
				}
			}
		}
		$npcGalaxyAllianceChoices = [];
		foreach ($npcPlayers as $npc) {
			if (!$npc->hasAlliance()) {
				continue;
			}
			$alliance = $npc->getAlliance();
			if (!$alliance->isNpcForHire() && $alliance->hasLeader() && $alliance->getLeader()->isNPC()) {
				$npcGalaxyAllianceChoices[$alliance->getAllianceID()] = $alliance->getAllianceDisplayName();
			}
		}

		$template->pageRenderer = fn() => NpcManageRenderer::render(
			SelectGameHREF: new NpcManageSelectProcessor()->href(),
			Message: $this->message,
			Games: $games,
			SelectedGameID: $selectedGameID,
			AddAccountHREF: new NpcManageAddAccountProcessor($selectedGameID)->href(),
			NextLogin: 'npc' . $nextNpcID,
			Npcs: $npcs,
			NpcGalaxyChoices: $npcGalaxyChoices,
			NpcGalaxyAllianceChoices: $npcGalaxyAllianceChoices,
			SetupNpcGalaxyHref: new NpcManageSetupGalaxyProcessor($selectedGameID)->href(),
			ShipTypes: $shipTypes,
		);
	}

}
