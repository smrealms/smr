<?php declare(strict_types=1);

namespace Smr\Npc;

use Exception;
use Smr\Database;
use Smr\Epoch;
use Smr\Exceptions\SectorLockTimeout;
use Smr\Npc\Exceptions\FinalAction;
use Smr\Page\PlayerPageProcessor;
use Smr\Pages\Player\AllianceManageNpcsDismissProcessor;
use Smr\Player;
use Smr\SectorLock;
use Smr\Session;

abstract class NpcActor {

	protected readonly int $playerID;
	protected bool $hired;
	protected int $actions = 0;
	protected bool $started = false;
	private bool $deadBeforeStart;
	private bool $returningToSafety = false;

	public function __construct(Player $player) {
		if (!$player->isNPC()) {
			throw new Exception('Player is not an NPC!');
		}
		$this->playerID = $player->getPlayerID();
		$this->hired = $player->isHiredNPC();
		$this->deadBeforeStart = $player->isDead();

		debug('Player Status', [
			'Game' => $player->getGame()->getDisplayName(),
			'Player' => $player->getPlayerName(),
			'Ship' => $player->getShip()->getName(),
			'Turns' => $player->getTurnsAtTime(time()),
			'Credits' => $player->getCredits(),
			'Exp' => $player->getExperience(),
			'Alliance' => $player->getAlliance()->getAllianceName(),
		]);
	}

	/**
	 * Prepare the player once, under the sector lock. Return true on first startup.
	 */
	protected function startWork(
		Player $player,
		bool $dropNewbieTurns = false,
		bool $tryUpgrade = true,
		bool $repair = true,
	): bool {
		if ($this->started) {
			return false;
		}

		// Ensure the NPC doesn't think it's under attack at startup,
		// since this could cause it to get stuck in a loop in Fed.
		$player->setUnderAttack(false);

		// Forget any previously plotted course. There should be none,
		// but this ensures a clean startup even if shutdown was unclean.
		$player->deletePlottedCourse();

		// Upgrade ship if possible, reset hardware to max, etc.
		setupShip($player, tryUpgrade: $tryUpgrade, repair: $repair);

		// Launch from planet, if necessary
		$player->setLandedOnPlanet(false);

		// Combat NPCs must drop their newbie turns
		if ($dropNewbieTurns) {
			$player->setNewbieTurns(0);
		}

		$this->started = true;
		return true;
	}

	protected function hasMinimumTurns(Player $player): bool {
		return $player->getTurns() >= NPC_LOW_TURNS;
	}

	protected static function getNpcGalaxyID(Player $player): ?int {
		if ($player->hasAlliance()) {
			$alliance = $player->getAlliance();
			if ($alliance->hasLeader()) {
				$leader = $alliance->getLeader();
				// This *must* be null for NPCs in normal player alliances!
				if ($leader->isNPC()) {
					return $leader->getPlanet()?->getGalaxy()->getGalaxyID();
				}
			}
		}
		return null;
	}

	protected function refreshPlayer(): Player {
		return Player::getPlayer($this->playerID, forceUpdate: true);
	}

	public function shutdown(): void {
		$player = $this->lockPlayerSector($this->refreshPlayer());
		$sector = $player->getSector();
		if ($player->canFight() && $sector->hasX('SafeFed', $player)) {
			debug('Disarming so we can get Fed protection');
			$player->getShip()->setCDs(0);
			$player->getShip()->removeAllWeapons();
			$player->getShip()->update();
		} elseif ($sector->hasPlanet()) {
			$planet = $sector->getPlanet();
			if (!$planet->hasOwner() || $planet->getOwner()->sameAlliance($player)) {
				debug('Landing on planet');
				// Technically we don't need to land if we have newbie turns,
				// but the intent here is to keep the NPCs hidden.
				$player->setNewbieTurns(0);
				$player->setLandedOnPlanet(true);
				$player->update();
			}
		}

		$this->finishWork($player);
		debug('NPC actions: ' . $this->actions);
	}

	protected function finishWork(Player $player): void {}

	final public function nextAction(): void {
		try {
			$this->processNextAction();
		} finally {
			$this->actions++;
		}
	}

	abstract protected function processNextAction(): void;

// TODO: this is too duplicative
	public function retreat(): never {
		$player = $this->lockPlayerSector($this->refreshPlayer());
		if ($player->isDead()) {
			$this->processDeath($player);
			throw new FinalAction();
		}
		$player->updateTurns();
		$this->executeAction($this->returnToSafety($player), $player);
	}

	protected function executeAction(PlayerPageProcessor $action, Player $player): never {
		debug('Executing action', $action);
		// The next "page request" must occur at an updated time.
		Epoch::update();
		Session::getInstance()->setCurrentPage($action);
		$action->build($player);
	}

	protected function lockPlayerSector(Player $player): Player {
		$lock = SectorLock::getInstance();

		// Retry once if combat moved the player while we waited for the lock.
		for ($attempt = 0; $attempt < 2; $attempt++) {
			$lock->acquireForPlayer($player);
			clearCaches(); // do not retain anything from before lock acquisition
			$player = $this->refreshPlayer();
			if ($player->getSectorID() === $lock->getSectorID()) {
				return $player;
			}

			$lock->release();
		}

		throw new SectorLockTimeout('Player sector kept changing while acquiring the sector lock.');
	}

	protected function processDeath(Player $player): void {
		debug('Some evil person killed us, let\'s move on now.');

		$player->setDead(false); // see death_processing.php
		$player->setNewbieWarning(false); // undo Player::killPlayer setting this to true

		// Once podded, NPCs return to the normal ship upgrade pathway.
		$db = Database::getInstance();
		$db->update(
			'npc_players',
			['lock_ship' => $db->escapeBoolean(false)],
			$player->SQLID,
		);

		// Hired traders quit their job after getting podded while acting.
		// If no action yet, don't dismiss since this might be a new employer.
		if ($this->hired && !$this->deadBeforeStart) {
			debug('Leaving alliance: ' . $player->getAlliance()->getAllianceName());
			AllianceManageNpcsDismissProcessor::dismissNpc($player, $player);
			$this->hired = false;
			throw new FinalAction();
		}
		$this->deadBeforeStart = false;
	}

	protected function moveToNextSector(Player $player): PlayerPageProcessor {
		$course = $player->getPlottedCourse();
		if ($course === false) {
			throw new Exception('Movement requires a plotted course.');
		}
		$nextSectorID = $course->getNextOnPath();
		$turns = $player->getSector()->getWarp() === $nextSectorID ? TURNS_PER_WARP : TURNS_PER_SECTOR;
		if ($player->getTurns() < $turns) {
			debug('Not enough turns to follow the plotted course');
			throw new FinalAction();
		}
		return moveToSector($player, $nextSectorID);
	}

	protected function isReturningToSafety(): bool {
		return $this->returningToSafety;
	}

	protected function returnToSafety(Player $player): PlayerPageProcessor {
		if (!$this->returningToSafety) {
			$this->returningToSafety = true;
			$player->deletePlottedCourse();
			return plotToSafety($player);
		}

		if (!$player->hasPlottedCourse()) {
			throw new FinalAction();
		}
		return $this->moveToNextSector($player);
	}

}
