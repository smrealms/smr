<?php declare(strict_types=1);

namespace SmrTest\lib;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Smr\Account;
use Smr\Container\DiContainer;
use Smr\Epoch;
use Smr\Player;
use Smr\Ship;
use SmrTest\Fakes\PlayerFake;
use SmrTest\Fakes\TurnPlayerFake;

#[CoversClass(Player::class)]
class PlayerTest extends TestCase {

	private const float TURN_SPEED = 10.0;
	private const int TURN_INTERVAL = 360; // (3600 / TURN_SPEED)

	#[Override]
	protected function tearDown(): void {
		DiContainer::initialize(false);
	}

	public function test_equals(): void {
		$createPlayer = function (int $playerID, int $uses): Player {
			$player = $this->getMockBuilder(Player::class)
				->disableOriginalConstructor()
				->onlyMethods(['getPlayerID'])
				->getMock();
			$player->expects(self::exactly($uses))->method('getPlayerID')->willReturn($playerID)->seal();
			return $player;
		};
		$first = $createPlayer(playerID: 10, uses: 4);
		$same = $createPlayer(playerID: 10, uses: 1);
		$different = $createPlayer(playerID: 11, uses: 1);

		self::assertTrue($first->equals($first));
		self::assertTrue($first->equals($same));
		self::assertFalse($first->equals($different));
	}

	#[TestWith([false, false])]
	#[TestWith(['<span class="green">Ship</span>', '<span class="green">Ship</span>'])]
	#[TestWith(['<img src="upload/logo.png">', false])]
	#[TestWith(['<span>Ship</span><IMG src="upload/logo.png">', false])]
	public function test_getCustomShipName_hides_images(string|false $name, string|false $expected): void {
		$player = new PlayerFake(gameID: 1, accountID: 1);
		new ReflectionProperty(Player::class, 'customShipName')->setValue($player, $name);

		self::assertSame($expected, $player->getCustomShipName(displayImages: false));
		// Filtering the name must not change the cached original.
		self::assertSame($name, $player->getCustomShipName());
	}

	public function test_takeTurns_creates_turn_debt(): void {
		// Start at 1 turn, take 3, go 2 turns into debt
		$now = 10_000;
		$turnsTaken = 3;
		$this->setTime($now);
		$player = $this->createPlayer(turns: 1, lastTurnUpdate: $now);

		$player->takeTurns($turnsTaken);
		$turnDebt = 2;

		self::assertSame(0, $player->getTurns());
		// Each turn takes 360 seconds at a speed of 10 turns per hour.
		self::assertSame($now + $turnDebt * self::TURN_INTERVAL, $player->getLastTurnUpdate());
		// The debt must be repaid before the next usable turn arrives.
		self::assertSame(($turnDebt + 1) * self::TURN_INTERVAL, $player->getTimeUntilNextTurn());
	}

	public function test_takeTurns_accounts_for_pending_turns_when_creating_debt(): void {
		// A stale lastTurnUpdate is effectively pending turns
		$now = 10_000;
		$pendingTurns = 2;
		$turnsTaken = $pendingTurns + 1;
		$this->setTime($now);
		$player = $this->createPlayer(
			turns: 0,
			lastTurnUpdate: $now - $pendingTurns * self::TURN_INTERVAL,
		);

		$player->takeTurns($turnsTaken);

		// Two pending turns offset two of the three turns taken, leaving one turn of debt.
		self::assertSame($now + self::TURN_INTERVAL, $player->getLastTurnUpdate());

		// Advance time and show we gain our turn at the proper time.
		$this->setTime($now + self::TURN_INTERVAL);
		$player->updateTurns();
		self::assertSame(0, $player->getTurns());

		$this->setTime($now + 2 * self::TURN_INTERVAL);
		$player->updateTurns();
		self::assertSame(1, $player->getTurns());
	}

	public function test_getTimeUntilNextTurn_handles_stale_turn_update(): void {
		$now = 10_000;
		$this->setTime($now);
		// One full turn and half of the next have elapsed, so 180 seconds remain.
		$player = $this->createPlayer(
			turns: 0,
			lastTurnUpdate: $now - self::TURN_INTERVAL - self::TURN_INTERVAL / 2,
		);

		self::assertSame(self::TURN_INTERVAL / 2, $player->getTimeUntilNextTurn());
	}

	public function test_getTurnsAtTime_projects_turns_without_mutating_player(): void {
		$lastTurnUpdate = 10_000;
		$turns = 5;
		$player = $this->createPlayer(turns: $turns, lastTurnUpdate: $lastTurnUpdate);

		self::assertSame($turns, $player->getTurnsAtTime($lastTurnUpdate));
		// A partial turn is not awarded until a full interval has elapsed.
		self::assertSame($turns, $player->getTurnsAtTime($lastTurnUpdate + self::TURN_INTERVAL - 1));
		self::assertSame($turns + 1, $player->getTurnsAtTime($lastTurnUpdate + self::TURN_INTERVAL));

		// Projected turns are always bounded by max turns.
		$maxTurns = $player->getMaxTurns();
		$timeAtMaxTurns = $lastTurnUpdate + ($maxTurns - $turns) * self::TURN_INTERVAL;
		self::assertSame($maxTurns - 1, $player->getTurnsAtTime($timeAtMaxTurns - 1));
		self::assertSame($maxTurns, $player->getTurnsAtTime($timeAtMaxTurns));
		self::assertSame($maxTurns, $player->getTurnsAtTime($timeAtMaxTurns + self::TURN_INTERVAL));

		// Make sure the Player attributes are unchanged.
		self::assertSame($turns, $player->getTurns());
		self::assertSame($lastTurnUpdate, $player->getLastTurnUpdate());
	}

	public function test_getTurnsAtTime_reflects_turn_debt(): void {
		$now = 10_000;
		// The next two intervals are needed to repay turn debt.
		$lastTurnUpdate = $now + 2 * self::TURN_INTERVAL;
		$player = $this->createPlayer(turns: 0, lastTurnUpdate: $lastTurnUpdate);

		self::assertSame(-2, $player->getTurnsAtTime($now));
		self::assertSame(0, $player->getTurnsAtTime($lastTurnUpdate));
		self::assertSame(1, $player->getTurnsAtTime($lastTurnUpdate + self::TURN_INTERVAL));
	}

	private function setTime(int $time): void {
		$epoch = $this->createStub(Epoch::class);
		$epoch->method('getTime')->willReturn($time);
		DiContainer::getContainer()->set(Epoch::class, $epoch);
	}

	private function createPlayer(int $turns, int $lastTurnUpdate): TurnPlayerFake {
		$ship = $this->createStub(Ship::class);
		$ship->method('getRealSpeed')->willReturn(self::TURN_SPEED);
		$account = $this->createStub(Account::class);
		$account->method('isValidated')->willReturn(true);

		return new TurnPlayerFake(
			ship: $ship,
			account: $account,
			turns: $turns,
			lastTurnUpdate: $lastTurnUpdate,
		);
	}

}
