<?php declare(strict_types=1);

namespace Smr\Npc;

use React\ChildProcess\Process;
use React\EventLoop\LoopInterface;
use Smr\Database;
use Throwable;

/**
 * Runs NPC self-rescheduling dispatch timers and supervises worker
 * subprocesses from launch to shutdown. Enforces global and per-schedule worker
 * limits.
 */
class NpcDriver {

	private const int SHUTDOWN_SECONDS = 20;

	/** @var array<int, array{schedule: ScheduleInterface, process: Process}> */
	private array $workers = [];
	private bool $stopping = false;

	/**
	 * @param list<ScheduleInterface> $schedules
	 */
	public function __construct(
		private readonly LoopInterface $loop,
		private readonly array $schedules,
		private readonly int $maxWorkers = 25, // global worker limit
	) {}

	public function run(): void {
		// Set up graceful termination
		$onStop = function(): void {
			if (!$this->stopping) {
				$this->stopping = true;
				$this->loop->futureTick($this->stopWorkers(...));
			}
		};
		$this->loop->addSignal(SIGTERM, $onStop);
		$this->loop->addSignal(SIGINT, $onStop);

		foreach ($this->schedules as $schedule) {
			$this->scheduleNextDispatch($schedule);
		}

		// Run the loop, and make sure we don't leak any workers afterwards
		error_log('Starting main driver loop');
		try {
			$this->loop->run();
		} finally {
			foreach ($this->workers as $worker) {
				$worker['process']->terminate(SIGKILL);
			}
		}
	}

	private function scheduleNextDispatch(ScheduleInterface $schedule): void {
		if ($this->stopping) {
			return;
		}

		$delay = $schedule->nextDelaySeconds();
		$this->loop->addTimer($delay, function() use ($schedule) {
			$this->dispatch($schedule);
			$this->scheduleNextDispatch($schedule);
		});
	}

	private function dispatch(ScheduleInterface $schedule): void {
		if ($this->stopping) {
			error_log('Shutdown requested. Skipping dispatch.');
			return;
		}

		// Check to see if we have open slots to start an NPC worker.
		$maxConcurrentForSchedule = $schedule->maxConcurrent();
		$availableSlots = $this->maxWorkers - count($this->workers);
		if ($maxConcurrentForSchedule !== null) {
			$workersForSchedule = count(array_filter(
				$this->workers,
				fn(array $worker): bool => $worker['schedule'] === $schedule,
			));
			$availableSlots = min($availableSlots, $maxConcurrentForSchedule - $workersForSchedule);
		}
		if ($availableSlots <= 0) {
			error_log('Insufficient worker slots. Skipping dispatch');
			return;
		}

		try {
			if (Database::getInstance()->select('game_disable')->hasRecord()) {
				error_log('Server is closed. Skipping dispatch.');
				return;
			}

			foreach ($schedule->selectCandidates() as $playerID) {
				if ($this->stopping) {
					break;
				}
				if (isset($this->workers[$playerID])) {
					continue;
				}
				$this->startWorker($playerID, $schedule);
				--$availableSlots;
				if ($availableSlots === 0) {
					break;
				}
			}
		} catch (Throwable $error) {
			error_log('Failed to dispatch NPC schedule ' . $schedule::class . ': ' . $error);
			logException($error);
		} finally {
			// Treat each dispatch as a fresh invocation. Cached game data can
			// become stale and the database connection can time out between calls.
			clearCaches();
			Database::resetInstance();
		}
	}

	private function startWorker(int $playerID, ScheduleInterface $schedule): void {
		error_log('Starting worker for NPC player ' . $playerID);

		// "exec" replaces the shell so signals are delivered to the PHP worker.
		$command = 'exec ' . escapeshellarg(PHP_BINARY)
			. ' ' . escapeshellarg(__DIR__ . '/npc.php') . ' --worker ' . $playerID
			. ' --type ' . escapeshellarg($schedule->type()->value);
		$worker = new Process(
			cmd: $command,
			fds: [
				0 => ['file', '/dev/null', 'r'],
				1 => ['file', '/npc_logs/player-' . $playerID . '.log', 'a'],
				2 => ['redirect', 1],
			],
		);

		// Listen for worker exit events. Add handler to the loop so that it is
		// guaranteed to run after the worker registration in the current
		// function completes (note: consequence of non-default Process fds).
		$worker->once('exit', function(?int $exitCode, ?int $signal) use ($playerID): void {
			$this->loop->futureTick(function() use ($playerID, $exitCode, $signal): void {
				$this->workerExited(playerID: $playerID, exitCode: $exitCode, signal: $signal);
			});
		});

		$worker->start($this->loop);
		$this->workers[$playerID] = ['schedule' => $schedule, 'process' => $worker];
	}

	private function workerExited(int $playerID, ?int $exitCode, ?int $signal): void {
		// Unregister the worker process
		unset($this->workers[$playerID]);

		// Stop the loop if instructed and this was the last running worker
		if ($this->stopping && $this->workers === []) {
			$this->loop->stop();
		}

		$msg = 'NPC worker for player ' . $playerID;
		if ($signal !== null) {
			$msg .= ' terminated by signal ' . $signal;
		} elseif ($exitCode !== 0) {
			$msg .= ' exited with code ' . ($exitCode ?? 'null');
		} else {
			$msg .= ' completed successfully';
		}
		error_log($msg);
	}

	private function stopWorkers(): void {
		if ($this->workers === []) {
			$this->loop->stop();
			return;
		}

		foreach ($this->workers as $worker) {
			$worker['process']->terminate(SIGTERM);
		}

		$this->loop->addTimer(self::SHUTDOWN_SECONDS, function() {
			foreach ($this->workers as $playerID => $worker) {
				if ($worker['process']->terminate(SIGKILL)) {
					error_log('NPC worker for player ' . $playerID . ' exceeded the shutdown grace period');
				}
			}
		});
	}

}
