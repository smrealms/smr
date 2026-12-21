<?php declare(strict_types=1);

namespace SmrTest\lib;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Smr\Account;
use Smr\Database;
use Smr\Exceptions\PlayerNotFound;
use Smr\Exceptions\UserError;
use Smr\Game;
use Smr\MissionState;
use Smr\Player;
use SmrTest\BaseIntegrationSpec;
use SmrTest\TestUtils;

#[CoversClass(Player::class)]
class PlayerIntegrationTest extends BaseIntegrationSpec {

	private static int $gameID = 42;

	#[Override]
	protected function tearDown(): void {
		Account::clearCache();
		Player::clearCache();
		MissionState::clearCache();
	}

	#[Override]
	public static function setUpBeforeClass(): void {
		// Make objects that must be accessed statically (can't be mocked)
		MissionState::clearCache();
		Player::clearCache();
		Game::createGame(self::$gameID)->setGameTypeID(Game::GAME_TYPE_DEFAULT);
	}

	#[Override]
	public static function tearDownAfterClass(): void {
		Game::clearCache();
	}

	public function test_createPlayer(): void {
		// Test arbitrary input
		$accountID = 2;
		$name = 'test';
		$raceID = RACE_HUMAN;
		$isNewbie = true;
		$isNpc = false;

		$player = Player::createPlayer($accountID, self::$gameID, $name, $raceID, $isNewbie, $isNpc);

		self::assertSame($accountID, $player->getAccountID());
		self::assertSame(self::$gameID, $player->getGameID());
		self::assertSame($name, $player->getPlayerName());
		self::assertSame($raceID, $player->getRaceID());
		self::assertSame($isNewbie, $player->hasNewbieStatus());
		self::assertSame($isNpc, $player->isNPC());
		self::assertSame(1, $player->getSectorID());
		self::assertGreaterThan(0, $player->getPlayerID());
		self::assertSame(1, $player->getPlayerNumber());
	}

	public function test_createPlayer_duplicate_name(): void {
		$name = 'test';
		Player::createPlayer(1, self::$gameID, $name, RACE_HUMAN, false);

		try {
			Player::createPlayer(2, self::$gameID, $name, RACE_HUMAN, false);
			self::fail('Expected duplicate player name to be rejected.');
		} catch (UserError $err) {
			self::assertSame('That player name already exists.', $err->getMessage());
		}

		// Make sure the second player creation got rolled back properly
		$db = Database::getInstance();
		self::assertSame(1, $db->count('player', ['game_id' => self::$gameID]));
	}

	public function test_createPlayer_reserved_name_by_other(): void {
		// Create an account with an HoF name set by the login
		$name = 'foo';
		$account = Account::createAccount($name, 'pw', 'test@test.com', 9, 0);

		// Try creating a player with the reserved name by a different account
		$nextAccountID = $account->getAccountID() + 1;
		try {
			Player::createPlayer($nextAccountID, self::$gameID, $name, RACE_HUMAN, false);
			self::fail('Expected another account\'s reserved player name to be rejected.');
		} catch (UserError $err) {
			self::assertStringStartsWith('That player name is reserved by another account.', $err->getMessage());
		}

		// Make sure the second player creation got rolled back properly
		$db = Database::getInstance();
		self::assertSame(0, $db->count('player', ['game_id' => self::$gameID]));
	}

	public function test_createPlayer_reserved_name_by_self(): void {
		// Create an account with an HoF name set by the login
		$name = 'foo';
		$account = Account::createAccount($name, 'pw', 'test@test.com', 9, 0);

		// Try creating a player with the reserved name by the same account
		$player = Player::createPlayer($account->getAccountID(), self::$gameID, $name, RACE_HUMAN, false);
		self::assertSame($player->getAccountID(), $account->getAccountID());
		self::assertSame($player->getPlayerName(), $account->getHofName());
	}

	public function test_createPlayer_increment_playerid(): void {
		$first = Player::createPlayer(1, self::$gameID, 'test1', RACE_HUMAN, false);
		$player = Player::createPlayer(2, self::$gameID, 'test2', RACE_HUMAN, false);
		self::assertSame($first->getPlayerID() + 1, $player->getPlayerID());
	}

	public function test_createPlayer_reports_duplicate_name_before_hof_name_reservation(): void {
		// Create existing player name and account HOF name that are the same
		$name = 'foo';
		$account = Account::createAccount($name, 'pw', 'test@test.com', 9, 0);
		Player::createPlayer($account->getAccountID(), self::$gameID, $name, RACE_HUMAN, false);

		// Make sure the player name conflict is reported before the HOF name conflict
		$nextAccountID = $account->getAccountID() + 1;
		$this->expectException(UserError::class);
		$this->expectExceptionMessageIs('That player name already exists.');
		Player::createPlayer($nextAccountID, self::$gameID, $name, RACE_HUMAN, false);
	}

	public function test_createPlayer_allows_name_in_another_game_and_restarts_player_number(): void {
		$otherGameID = self::$gameID + 1;
		Game::createGame($otherGameID)->setGameTypeID(Game::GAME_TYPE_DEFAULT);

		$firstPlayer = Player::createPlayer(1, self::$gameID, 'test', RACE_HUMAN, false);
		$secondPlayer = Player::createPlayer(2, $otherGameID, 'test', RACE_HUMAN, false);

		self::assertSame(1, $firstPlayer->getPlayerNumber());
		self::assertSame(1, $secondPlayer->getPlayerNumber());
	}

	public function test_getPlayer_returns_created_player(): void {
		// Given a player that is created
		$player1 = Player::createPlayer(1, self::$gameID, 'test1', RACE_HUMAN, false);
		// When we get the same player
		$player2 = Player::getPlayer($player1->getPlayerID());
		// Then they should be the same object
		self::assertSame($player1, $player2);

		// When we get the same player forcing a re-query from the database
		$player3 = Player::getPlayer($player1->getPlayerID(), forceUpdate: true);
		// Then they are not the same, but they are equal
		self::assertNotSame($player1, $player3);
		self::assertTrue($player1->equals($player3));
	}

	public function test_getPlayer_throws_when_no_record_found(): void {
		$this->expectException(PlayerNotFound::class);
		$this->expectExceptionMessageIs('Invalid playerID: 123');
		Player::getPlayer(123);
	}

	public function test_changePlayerName_throws_when_name_unchanged(): void {
		// Try changing name to the same name
		$name = 'test';
		$player = Player::createPlayer(1, self::$gameID, $name, RACE_HUMAN, false);
		$this->expectException(UserError::class);
		$this->expectExceptionMessageIs('Your player already has that name!');
		$player->changePlayerName($name);
	}

	public function test_changePlayerName_throws_when_name_is_in_use(): void {
		// Try changing name to a name that is already taken
		$name1 = 'test1';
		Player::createPlayer(1, self::$gameID, $name1, RACE_HUMAN, false);
		$player2 = Player::createPlayer(2, self::$gameID, 'test2', RACE_HUMAN, false);
		$this->expectException(UserError::class);
		$this->expectExceptionMessageIs('That name is already being used in this game!');
		$player2->changePlayerName($name1);
	}

	public function test_changePlayerName_throws_when_name_is_reserved(): void {
		// Try changing name to a reserved HoF name
		$name1 = 'test1';
		Account::createAccount($name1, 'pw', 'test@test.com', 9, 0);
		$player2 = Player::createPlayer(2, self::$gameID, 'test2', RACE_HUMAN, false);
		$this->expectException(UserError::class);
		$this->expectExceptionMessageIsOrContains('That player name is reserved by another account.');
		$player2->changePlayerName($name1);
	}

	public function test_changePlayerName_allows_case_change(): void {
		// Try changing name from 'test' to 'TEST'
		$name = 'test';
		$player = Player::createPlayer(1, self::$gameID, $name, RACE_HUMAN, false);
		$newName = strtoupper($name);
		self::assertNotEquals($name, $newName); // sanity check
		$player->changePlayerName($newName);
		self::assertSame($newName, $player->getPlayerName());
	}

	public function test_changePlayerName(): void {
		// Try changing name from 'test' to 'Wall-E' (as an admin)
		$player = Player::createPlayer(1, self::$gameID, 'test', RACE_HUMAN, false);
		$player->changePlayerName('Wall-E');
		self::assertSame('Wall-E', $player->getPlayerName());
		// Make sure we have NOT used the name change token
		self::assertFalse($player->isNameChanged());
	}

	public function test_changePlayerNameByPlayer(): void {
		// Try changing name from 'test' to 'Wall-E' (as a player)
		$player = Player::createPlayer(1, self::$gameID, 'test', RACE_HUMAN, false);
		$player->changePlayerNameByPlayer('Wall-E');
		self::assertSame('Wall-E', $player->getPlayerName());
		// Make sure we *have* used the name change token
		self::assertTrue($player->isNameChanged());
	}

	#[DataProvider('dataProvider_alignment')]
	public function test_alignment(int $alignment, bool $isGood, bool $isEvil, bool $isNeutral): void {
		// Create a player with a specific alignment
		$player = Player::createPlayer(1, self::$gameID, 'test', RACE_HUMAN, false);
		$player->setAlignment($alignment);

		// Test the alignment querying methods
		self::assertSame($alignment, $player->getAlignment());
		self::assertSame($isGood, $player->hasGoodAlignment());
		self::assertSame($isEvil, $player->hasEvilAlignment());
		self::assertSame($isNeutral, $player->hasNeutralAlignment());
	}

	/**
	 * @return array<array{int, bool, bool, bool}>
	 */
	public static function dataProvider_alignment(): array {
		// Test at, above, and below alignment thresholds
		return [
			[0, false, false, true],
			[ALIGNMENT_GOOD, true, false, false],
			[ALIGNMENT_GOOD + 1, true, false, false],
			[ALIGNMENT_GOOD - 1, false, false, true],
			[ALIGNMENT_EVIL, false, true, false],
			[ALIGNMENT_EVIL + 1, false, false, true],
			[ALIGNMENT_EVIL - 1, false, true, false],
		];
	}

	public function test_isNewbieCombatant(): void {
		$player1 = Player::createPlayer(1, self::$gameID, 'test1', RACE_HUMAN, true);

		// True if player has newbie status
		self::assertTrue($player1->isNewbieCombatant());

		// False if both players have newbie status
		$player2 = Player::createPlayer(2, self::$gameID, 'test2', RACE_HUMAN, true);
		self::assertFalse($player1->isNewbieCombatant($player2));

		// True if player has newbie status and other player does not
		$player3 = Player::createPlayer(3, self::$gameID, 'test3', RACE_HUMAN, false);
		self::assertTrue($player1->isNewbieCombatant($player3));

		// False if player is in a ship with too large an attack rating
		$player1->setShipTypeID(SHIP_TYPE_MOTHER_SHIP);
		self::assertFalse($player1->isNewbieCombatant());
	}

	public function test_sameAlliance(): void {
		$player1 = Player::createPlayer(1, self::$gameID, 'test1', RACE_HUMAN, true);
		$player2 = Player::createPlayer(2, self::$gameID, 'test2', RACE_HUMAN, true);

		// True if the players are identical, and not in an alliance
		self::assertTrue($player1->sameAlliance($player1));

		// False if both players are not in an alliance
		self::assertFalse($player1->sameAlliance($player2));

		// True if the players are identical, and in an alliance
		$setter1 = TestUtils::getPrivateMethod($player1, 'setAllianceID');
		$setter1->invoke($player1, 42);
		self::assertTrue($player1->sameAlliance($player1));

		// True if both players are in the same alliance
		$setter2 = TestUtils::getPrivateMethod($player2, 'setAllianceID');
		$setter2->invoke($player2, 42);
		self::assertTrue($player1->sameAlliance($player2));

		// False if players are in different alliances
		$setter2->invoke($player2, 43);
		self::assertFalse($player1->sameAlliance($player2));
	}

	public function test_setSectorID_clears_pending_sector_message(): void {
		$player = Player::createPlayer(1, self::$gameID, 'test', RACE_HUMAN, false);
		$db = Database::getInstance();
		$db->insert('sector_message', [
			'player_id' => $player->getPlayerID(),
			'game_id' => $player->getGameID(),
			'message' => '[ATTACK_RESULTS]1',
		]);

		$player->setSectorID(2);

		self::assertSame(0, $db->count('sector_message', $player->SQLID));
	}

}
