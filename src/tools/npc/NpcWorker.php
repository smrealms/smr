<?php declare(strict_types=1);

namespace Smr\Npc;

use Smr\Epoch;
use Smr\Exceptions\SectorLockTimeout;
use Smr\Npc\Exceptions\FinalAction;
use Smr\Npc\Exceptions\ForwardAction;
use Smr\NpcLock;
use Smr\Page\Page;
use Smr\Player;
use Smr\SectorLock;
use Smr\Session;

class NpcWorker {

	private bool $stopping = false;

	public function __construct(
		private readonly int $playerID,
	) {
		// Workers finish their current action before stopping.
		pcntl_async_signals(true);
		pcntl_signal(SIGTERM, $this->stop(...));
		pcntl_signal(SIGINT, $this->stop(...));
	}

	private function stop(): void {
		$this->stopping = true;
	}

	public function run(): void {
		if ($this->stopping) {
			return;
		}

		// Note that since this lock is tied to the database connection,
		// workers cannot reconnect to recover from a failed connection.
		NpcLock::withLock($this->playerID, $this->runActor(...));
	}

	private function runActor(): void {
		$player = Player::getPlayer($this->playerID);
		$session = Session::getInstance();
		$session->setCurrentPage(new Page());
		$session->setAccount($player->getAccount());
		$session->updateGame($player->getGameID());
		debug('Starting NPC worker', $this->playerID);

		Epoch::update();
		try {
			$actor = new NpcActor($this->playerID);
		} catch (FinalAction) {
			// Startup conditions not satisfied
			return;
		}

		// Loop over actions for this NPC.
		while (!$this->stopping) {
			Epoch::update();
			try {
				$actor->processNextAction();
			} catch (SectorLockTimeout $error) {
				// On timeout, skip this action and select a new action. This is
				// comparable to refreshing the page rather than aborting uncleanly.
				debug('Caught ' . $error::class . ' exception. Will try another action.');
			} catch (ForwardAction) {
				// The processor forwarded to the next action.
			} catch (FinalAction) {
				break;
			} finally {
				$this->finishAction();
			}
			// Small sleep between actions
			sleepNPC();
		}

		try {
			$actor->shutdown();
		} finally {
			$this->finishAction();
		}
		debug('Finished NPC worker', $this->playerID);
	}

	private function finishAction(): void {
		// Save any changes made during this action, then discard caches
		// because other players may have changed their underlying data.
		try {
			saveAllAndReleaseLock(updateSession: false);
		} finally {
			SectorLock::resetInstance();
			clearCaches();
		}
	}

}
