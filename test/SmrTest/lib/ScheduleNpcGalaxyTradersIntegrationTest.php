<?php declare(strict_types=1);

namespace SmrTest\lib;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Smr\Alliance;
use Smr\Database;
use Smr\DatabaseShip;
use Smr\Galaxy;
use Smr\Game;
use Smr\MissionState;
use Smr\Npc\NpcActor;
use Smr\Npc\ScheduleNpcGalaxyTraders;
use Smr\Npc\ScheduleTraders;
use Smr\Planet;
use Smr\Player;
use Smr\Port;
use Smr\Sector;
use SmrTest\BaseIntegrationSpec;

#[CoversClass(ScheduleNpcGalaxyTraders::class)]
#[CoversClass(ScheduleTraders::class)]
#[CoversClass(NpcActor::class)]
class ScheduleNpcGalaxyTradersIntegrationTest extends BaseIntegrationSpec {

	#[Override]
	protected function tearDown(): void {
		Alliance::clearCache();
		DatabaseShip::clearCache();
		Galaxy::clearCache();
		Game::clearCache();
		MissionState::clearCache();
		Planet::clearCache();
		Player::clearCache();
		Port::clearCache();
		Sector::clearCache();
	}

	public function test_selectCandidates_requires_npc_galaxy_and_max_turns(): void {
		$gameID = 42;
		$now = time();
		$db = Database::getInstance();
		$db->insert('game', [
			'game_id' => $gameID,
			'game_name' => 'NPC galaxy traders',
			'game_description' => 'Trader dispatch fixture',
			// Keep the game active throughout the test.
			'join_time' => $now - 3600,
			'start_time' => $now - 3600,
			'end_time' => $now + 3600,
			'max_turns' => 2 * NPC_LOW_TURNS,
			'game_type' => Game::GAME_TYPE_DEFAULT,
			'alliance_max_players' => 10,
			'alliance_max_vets' => 10,
			'starting_credits' => 0,
		]);
		$player = Player::createPlayer(
			accountID: 2,
			gameID: $gameID,
			playerName: 'Trader',
			raceID: RACE_HUMAN,
			isNewbie: false,
			npc: true,
		);
		$id = $player->getPlayerID();
		$alliance = Alliance::createAlliance($gameID, 'NPC traders');
		$player->joinAlliance($alliance->getAllianceID(), log: false);
		$alliance->setLeaderPlayerID($id);
		$alliance->update();
		$sector = Sector::createSector(gameID: $gameID, sectorID: $player->getSectorID());
		$sector->setGalaxyID(1);
		$player->setNewbieTurns(0);
		$player->setTurns($player->getMaxTurns());
		$player->setLastTurnUpdate($now);
		$player->update();
		$db->insert('npc_players', [...$player->SQLID, 'game_id' => $gameID]);

		$hourly = new ScheduleTraders();
		$galaxyTraders = new ScheduleNpcGalaxyTraders();
		self::assertSame(2, $hourly->maxConcurrent());
		self::assertNull($galaxyTraders->maxConcurrent());
		self::assertSame(300.0, $galaxyTraders->nextDelaySeconds());
		// An NPC alliance without a planet still uses the hourly schedule.
		self::assertContains($id, $hourly->selectCandidates());
		self::assertNotContains($id, $galaxyTraders->selectCandidates());

		Galaxy::createGalaxy(gameID: $gameID, galaxyID: 1);
		$planet = $sector->createPlanet(inhabitableTime: 0);
		$planet->setOwnerPlayerID($id);
		$planet->update();
		// Owning a planet gives this NPC alliance its own galaxy schedule.
		self::assertNotContains($id, $hourly->selectCandidates());
		self::assertContains($id, $galaxyTraders->selectCandidates());

		// A galaxy trader with one turn missing must wait for the next poll.
		$player->setTurns($player->getMaxTurns() - 1);
		$player->setLastTurnUpdate(time());
		$player->update();
		self::assertNotContains($id, $galaxyTraders->selectCandidates());

		// Dispatch uses regenerated turns even when the stored turn count is stale.
		$player->setLastTurnUpdate(time() - 3600);
		$player->update();
		self::assertContains($id, $galaxyTraders->selectCandidates());
	}

}
