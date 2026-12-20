<?php declare(strict_types=1);

namespace Smr\Npc;

use Smr\Database;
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

	private const int ACQUIRE_LOCK_TIMEOUT = 5; // in seconds

	private bool $stopping = false;
	private ?NpcActor $actor = null;

	public function __construct(
		private readonly int $playerID,
		private readonly NpcType $expectedType,
	) {
		// Workers try to stop gracefully (e.g. return to safety)
		pcntl_async_signals(true);
		pcntl_signal(SIGTERM, $this->stop(...));
		pcntl_signal(SIGINT, $this->stop(...));
	}

	private function stop(): void {
		$this->stopping = true;
		if ($this->actor !== null) {
			$this->actor->stopping = true;
		}
	}

	public function run(): void {
		// Note that since this lock is tied to the database connection,
		// workers cannot reconnect to recover from a failed connection.
		debug('Starting NPC worker for player ' . $this->playerID);
		$gotLock = NpcLock::withLock(
			playerID: $this->playerID,
			operation: $this->runActor(...),
			timeout: self::ACQUIRE_LOCK_TIMEOUT,
		);
		if (!$gotLock) {
			debug('Could not acquire lock after ' . self::ACQUIRE_LOCK_TIMEOUT . ' seconds!');
		}
	}

	private function runActor(): void {
		$player = Player::getPlayer($this->playerID, forceUpdate: true);
		$settings = Database::getInstance()->select('npc_players', $player->SQLID, ['active', 'npc_type']);
		$record = $settings->record();
		$type = NpcType::from($record->getString('npc_type'));
		if (!$record->getBoolean('active') || $this->expectedType !== $type) {
			debug('NPC status has changed since starting this worker. Exiting.');
			return;
		}
		$session = Session::getInstance();
		$session->setCurrentPage(new Page());
		$session->setAccount($player->getAccount());
		$session->updateGame($player->getGameID());

		try {
			$this->actor = $type->createActor($player);
		} catch (FinalAction) {
			// Startup conditions not satisfied
			return;
		}

		if ($this->stopping) {
			return;
		}

		// Loop over actions for this NPC.
		while (true) {
			Epoch::update();
			try {
				$this->actor->nextAction();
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
			sleepNPC($this->stopping);
		}

		try {
			$this->actor->shutdown();
		} finally {
			$this->finishAction();
		}
		debug('Finished NPC worker for player ' . $this->playerID);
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
