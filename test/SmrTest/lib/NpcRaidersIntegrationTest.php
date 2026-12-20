<?php declare(strict_types=1);

namespace SmrTest\lib;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use Smr\Alliance;
use Smr\Database;
use Smr\DatabaseShip;
use Smr\Game;
use Smr\MissionState;
use Smr\Npc\NpcRaiders;
use Smr\Npc\NpcType;
use Smr\Npc\ScheduleRaiders;
use Smr\Npc\ScheduleTraders;
use Smr\Planet;
use Smr\Player;
use Smr\Port;
use Smr\Sector;
use SmrTest\BaseIntegrationSpec;

#[CoversClass(NpcRaiders::class)]
#[CoversClass(Alliance::class)]
#[CoversClass(ScheduleTraders::class)]
#[CoversClass(ScheduleRaiders::class)]
#[CoversFunction('shared_channel_msg_op_list')]
class NpcRaidersIntegrationTest extends BaseIntegrationSpec {

	protected function tearDown(): void {
		Alliance::clearCache();
		DatabaseShip::clearCache();
		Game::clearCache();
		MissionState::clearCache();
		Player::clearCache();
		Planet::clearCache();
		Port::clearCache();
		Sector::clearCache();
	}

	public function test_activeOperations_requires_raider_flagship_and_current_operation(): void {
		$game = Game::createGame(42);
		// Start the operation one minute ago so that both schedulers can run.
		$start = time() - 60;
		$expiry = $start + 7200;
		$game->setName('Raider test');
		$game->setDescription('Raider eligibility fixture');
		$game->setJoinTime($start - 100);
		$game->setStartTime($start - 100);
		$game->setEndTime($expiry + 100);
		$game->setGameTypeID(Game::GAME_TYPE_DEFAULT);
		// Allow enough turns to exceed the Raider dispatch threshold.
		$game->setMaxTurns(2 * NPC_LOW_TURNS);
		$game->setStartTurnHours(1);
		$game->setMaxPlayers(10);
		$game->setCreditsNeeded(0);
		$game->setGameSpeed(1.0);
		$game->setEnabled(true);
		$game->setIgnoreStats(false);
		$game->setAllianceMaxPlayers(10);
		$game->setAllianceMaxVets(10);
		$game->setStartingCredits(0);
		$game->setDestroyPorts(true);
		$game->save();
		$alliance = Alliance::createAlliance($game->getGameID(), 'Raider test');
		// Dispatch only checks whether the stored flagship ID is positive.
		$flagshipPlayerID = 123;
		$alliance->setFlagshipPlayerID($flagshipPlayerID);
		$alliance->update();

		$raider = Player::createPlayer(
			accountID: 2,
			gameID: $game->getGameID(),
			playerName: 'Raider',
			raceID: RACE_HUMAN,
			isNewbie: false,
			npc: true,
		);
		$raider->joinAlliance($alliance->getAllianceID(), log: false);
		// Make the NPC eligible for dispatch regardless of the Trader's random turn threshold.
		$raider->setTurns($game->getMaxTurns());
		$raider->setNewbieTurns(0);
		Sector::createSector(gameID: $game->getGameID(), sectorID: $raider->getSectorID());
		$raider->update();
		$db = Database::getInstance();
		$db->insert('alliance_has_op', [...$alliance->SQLID, 'time' => $start]);
		$db->replace('npc_players', [...$raider->SQLID, 'game_id' => $game->getGameID()]);
		$id = $raider->getPlayerID();

		// The default Trader role is eligible for trading only.
		self::assertSame([], NpcRaiders::activeOperations($start));
		self::assertContains($id, new ScheduleTraders()->selectCandidates());
		// Switching to Sleeper excludes the NPC from both schedules.
		$db->update('npc_players', ['npc_type' => NpcType::Sleeper->value], $raider->SQLID);
		self::assertSame([], NpcRaiders::activeOperations($start));
		self::assertNotContains($id, new ScheduleTraders()->selectCandidates());
		self::assertNotContains($id, new ScheduleRaiders()->selectCandidates());
		// Switching to Raider makes the NPC eligible for active operations.
		$db->update('npc_players', ['npc_type' => NpcType::Raider->value], $raider->SQLID);
		self::assertContains($id, new ScheduleRaiders()->selectCandidates());
		self::assertSame([], NpcRaiders::activeOperations($start - 1));
		self::assertSame([$id => $start], NpcRaiders::activeOperations($start));
		self::assertSame([$id => $start], NpcRaiders::activeOperations(now: $expiry - 1, playerID: $id));
		// No player has ID zero, and a non-null filter should exclude the active Raider.
		self::assertSame([], NpcRaiders::activeOperations(now: $start, playerID: 0));
		self::assertSame([], NpcRaiders::activeOperations($expiry));
		$alliance->setFlagshipPlayerID(0);
		$alliance->update();
		self::assertSame([], NpcRaiders::activeOperations($start));
		$alliance->setFlagshipPlayerID($flagshipPlayerID);
		$alliance->update();
		$db->delete('alliance_has_op', $alliance->SQLID);
		self::assertSame([], NpcRaiders::activeOperations($start));
	}

	public function test_syncOpResponses_tracks_raiders_before_the_operation(): void {
		require_once(TOOLS . 'chat_helpers/channel_msg_op_list.php');

		$gameID = 42;
		Game::createGame($gameID)->setGameTypeID(Game::GAME_TYPE_DEFAULT);
		$alliance = Alliance::createAlliance($gameID, 'Raiders');
		$leader = Player::createPlayer(
			accountID: 1,
			gameID: $gameID,
			playerName: 'Commander',
			raceID: RACE_HUMAN,
			isNewbie: false,
		);
		$raider = Player::createPlayer(
			accountID: 2,
			gameID: $gameID,
			playerName: 'Raider',
			raceID: RACE_HUMAN,
			isNewbie: false,
			npc: true,
		);
		foreach ([$leader, $raider] as $member) {
			$member->joinAlliance($alliance->getAllianceID(), log: false);
			$member->update();
		}

		$db = Database::getInstance();
		$db->replace('npc_players', [...$raider->SQLID, 'game_id' => $gameID, 'npc_type' => NpcType::Raider->value]);
		// Schedule one hour ahead to verify signups before any Raider worker can start.
		$start = time() + 3600;
		$alliance->scheduleOperation($start);
		self::assertSame(['No one has responded to the upcoming op.'], shared_channel_msg_op_list($leader));

		$db->insert('alliance_has_op_response', [...$alliance->SQLID, ...$leader->SQLID, 'response' => 'MAYBE']);
		$alliance->setFlagshipPlayerID($leader->getPlayerID());
		$alliance->update();
		NpcRaiders::syncOpResponses($alliance);
		NpcRaiders::syncOpResponses($alliance);
		self::assertSame(
			['YES (1):', '* Raider', 'MAYBE (1):', '* Commander'],
			shared_channel_msg_op_list($leader),
		);

		$db->update('npc_players', ['npc_type' => NpcType::Trader->value], $raider->SQLID);
		NpcRaiders::syncOpResponses($alliance);
		self::assertSame(['MAYBE (1):', '* Commander'], shared_channel_msg_op_list($leader));

		$db->update('npc_players', ['npc_type' => NpcType::Raider->value], $raider->SQLID);
		NpcRaiders::syncOpResponses($alliance);
		self::assertSame(
			['YES (1):', '* Raider', 'MAYBE (1):', '* Commander'],
			shared_channel_msg_op_list($leader),
		);

		// Switching to Sleeper removes the NPC's automatic YES response.
		$db->update('npc_players', ['npc_type' => NpcType::Sleeper->value], $raider->SQLID);
		NpcRaiders::syncOpResponses($alliance);
		self::assertSame(['MAYBE (1):', '* Commander'], shared_channel_msg_op_list($leader));
		$db->update('npc_players', ['npc_type' => NpcType::Raider->value], $raider->SQLID);
		NpcRaiders::syncOpResponses($alliance);

		$alliance->cancelOperation();
		NpcRaiders::syncOpResponses($alliance);
		self::assertSame(0, $db->count('alliance_has_op_response', $alliance->SQLID));
		$alliance->scheduleOperation($start + 3600);
		self::assertSame(['YES (1):', '* Raider'], shared_channel_msg_op_list($leader));

		$alliance->setFlagshipPlayerID(0);
		$alliance->update();
		NpcRaiders::syncOpResponses($alliance);
		self::assertSame(['No one has responded to the upcoming op.'], shared_channel_msg_op_list($leader));
	}

	public function test_recentAttackTarget_follows_latest_live_enemy_target(): void {
		$gameID = 42;
		Game::createGame($gameID)->setGameTypeID(Game::GAME_TYPE_DEFAULT);
		$raider = Player::createPlayer(
			accountID: 1,
			gameID: $gameID,
			playerName: 'Raider',
			raceID: RACE_HUMAN,
			isNewbie: false,
			npc: true,
		);
		$owner = Player::createPlayer(
			accountID: 2,
			gameID: $gameID,
			playerName: 'Enemy NPC',
			raceID: RACE_HUMAN,
			isNewbie: false,
			npc: true,
		);
		$human = Player::createPlayer(
			accountID: 3,
			gameID: $gameID,
			playerName: 'Human',
			raceID: RACE_HUMAN,
			isNewbie: false,
		);
		$alliance = Alliance::createAlliance($gameID, 'Raiders');
		$raider->joinAlliance($alliance->getAllianceID(), log: false);

		$portSector = Sector::createSector(gameID: $gameID, sectorID: 50);
		$planetSector = Sector::createSector(gameID: $gameID, sectorID: 51);
		$port = $portSector->createPort();
		$port->setArmour(100);
		$planet = Planet::createPlanet(gameID: $gameID, sectorID: 51, inhabitableTime: 0);
		$planet->setOwnerPlayerID($owner->getPlayerID());
		$planet->setBuilding(buildingTypeID: PLANET_BUNKER, number: 1);
		$planet->setArmour($planet->getMaxArmour());

		$db = Database::getInstance();
		$start = 1000;
		$portAttack = [...$raider->SQLID, ...$portSector->SQLID];
		$planetAttack = [...$raider->SQLID, ...$planetSector->SQLID];
		// The first port round was outside the op. A second round is at its start.
		$db->insert('player_attacks_port', [...$portAttack, 'time' => $start - 1]);
		self::assertNull(NpcRaiders::recentAttackTarget($raider, opStart: $start));
		$db->update('player_attacks_port', ['time' => $start], $portAttack);
		self::assertSame($port, NpcRaiders::recentAttackTarget($raider, opStart: $start));
		// A planet round one second later takes precedence over the port round.
		$db->insert('player_attacks_planet', [...$planetAttack, 'time' => $start + 1]);
		self::assertSame($planet, NpcRaiders::recentAttackTarget($raider, opStart: $start));

		$planet->setOwnerPlayerID($raider->getPlayerID());
		self::assertNull(NpcRaiders::recentAttackTarget($raider, opStart: $start));
		$planet->setOwnerPlayerID($human->getPlayerID());
		self::assertNull(NpcRaiders::recentAttackTarget($raider, opStart: $start));
		$planet->removeOwner();
		self::assertNull(NpcRaiders::recentAttackTarget($raider, opStart: $start));
		$planet->setOwnerPlayerID($owner->getPlayerID());
		$planet->setArmour(0);
		self::assertNull(NpcRaiders::recentAttackTarget($raider, opStart: $start));

		// Busting a planet removes its attack records, exposing the earlier port round.
		$db->delete('player_attacks_planet', $planetAttack);
		self::assertSame($port, NpcRaiders::recentAttackTarget($raider, opStart: $start));
		$port->setArmour(0);
		self::assertNull(NpcRaiders::recentAttackTarget($raider, opStart: $start));
	}

}
