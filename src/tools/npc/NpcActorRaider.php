<?php declare(strict_types=1);

namespace Smr\Npc;

use Override;
use Smr\Alliance;
use Smr\Database;
use Smr\Epoch;
use Smr\HardwareType;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;
use Throwable;

class NpcActorRaider extends NpcActor {

	private const array DEFENSIVE_HARDWARE = [HARDWARE_SHIELDS, HARDWARE_ARMOUR, HARDWARE_COMBAT];

	private ?int $repairTransactionID = null;
	private ?int $repairNoticeRecipient = null;
	private bool $nextActionLogIdle = true;

	#[Override]
	protected function processNextAction(): void {
		$player = $this->lockPlayerSector($this->refreshPlayer());
		$action = $this->getNextAction($player);
		if ($action !== null) {
			$this->executeAction($action, $player);
		}
	}

	private function getNextAction(Player $player): ?PlayerPageProcessor {
		$player->updateTurns();

		if ($player->isDead()) {
			$this->processDeath($player);
		}

		// Check stopping conditions
		if ($this->needsReturnToSafety()) {
			return $this->returnToSafety($player);
		}
		if (!$this->hasMinimumTurns($player)) {
			debug('Low Turns: ' . $player->getTurns());
			return $this->returnToSafety($player);
		}
		$now = Epoch::time();
		$opStart = NpcRaiders::activeOperations(now: $now, playerID: $this->playerID)[$this->playerID] ?? null;
		if ($opStart === null) {
			debug('No active operation, returning to safety');
			return $this->returnToSafety($player);
		}

		// Don't automatically repair to avoid abuse with starting/stopping ops
		// to get free repairs.
		if ($this->startWork($player, dropNewbieTurns: true, tryUpgrade: false, repair: false)) {
			NpcRaiders::syncOpResponses($player->getAlliance());
		}
		return $this->getRaidAction($player, opStart: $opStart, now: $now);
	}

	private function getRaidAction(Player $player, int $opStart, int $now): ?PlayerPageProcessor {
		$logIdle = $this->nextActionLogIdle;
		$this->nextActionLogIdle = true;

		$attackTarget = NpcRaiders::recentAttackTarget($player, opStart: $opStart);
		$flagshipPlayerID = $player->getAlliance()->getFlagshipPlayerID();
		if ($attackTarget === null && $flagshipPlayerID === 0) {
			debug('No raid target or flagship, returning to safety');
			return $this->returnToSafety($player);
		}

		$ship = $player->getShip();
		if ($attackTarget === null || NpcRaiders::isTargetLethal($ship, $attackTarget)) {
			foreach (self::DEFENSIVE_HARDWARE as $hardwareID) {
				if ($ship->hasMaxHardware($hardwareID)) {
					continue;
				}
				if (plotToNearest($player, HardwareType::get($hardwareID))) {
					return $this->moveToNextSector($player);
				}
				return $this->repair($player, $opStart);
			}
		}

		$destination = $attackTarget?->getSector() ?? Player::getPlayer($flagshipPlayerID)->getSector();
		if ($destination->equals($player->getSector())) {
			// Only log repeated hold actions once
			if ($logIdle) {
				debug('In target sector #' . $destination->getSectorID() . '. Holding position.');
			}
			$this->nextActionLogIdle = false;
		} elseif (plotToNearest($player, $destination)) {
			return $this->moveToNextSector($player);
		}
		$player->deletePlottedCourse();
		return null;
	}

	private function repair(Player $player, int $opStart): ?PlayerPageProcessor {
		$ship = $player->getShip();
		$purchases = [];
		$total = 0;
		foreach (self::DEFENSIVE_HARDWARE as $hardwareID) {
			$amount = $ship->getType()->getMaxHardware($hardwareID) - $ship->getHardware($hardwareID);
			if ($amount <= 0) {
				continue;
			}
			$hardware = HardwareType::get($hardwareID);
			if (!$player->getSector()->hasX($hardware, $player)) {
				continue;
			}
			$purchases[$hardwareID] = $amount;
			$total += $hardware->cost * $amount;
		}
		if ($total === 0) {
			debug('Could not successfully repair ship');
			return $this->returnToSafety($player);
		}

		$db = Database::getInstance();
		$alliance = $player->getAlliance();
		try {
			$transactionID = $db->transaction(
				function() use ($db, $ship, $alliance, $purchases, $total): ?int {
					if (!$alliance->tryDecreaseBank($total)) {
						return null;
					}
					debug('Withdrawing ' . $total . ' credits for repairs');
					foreach ($purchases as $id => $amount) {
						$ship->increaseHardware($id, $amount);
					}
					$ship->update();
					if ($this->repairTransactionID !== null) {
						$updated = $db->write(
							'UPDATE alliance_bank_transactions
							SET amount = amount + :amount, time = :time
							WHERE transaction_id = :transaction_id AND ' . Alliance::SQL,
							[
								...$alliance->SQLID,
								'transaction_id' => $this->repairTransactionID,
								'amount' => $total,
								'time' => Epoch::time(),
							],
						);
						if ($updated > 0) {
							return $this->repairTransactionID;
						}
					}

					return $db->insertAutoIncrement('alliance_bank_transactions', [
						...$alliance->SQLID,
						'time' => Epoch::time(),
						'player_id' => $this->playerID,
						'reason' => 'Raider repairs',
						'transaction' => 'Payment',
						'amount' => $total,
					]);
				},
			);
		} catch (Throwable $error) {
			clearCaches();
			throw $error;
		}

		if ($transactionID === null) {
			$this->notifyFlagshipOfRepairShortfall($player, cost: $total, opStart: $opStart);
		} else {
			$this->repairTransactionID = $transactionID;
			$this->repairNoticeRecipient = null;
		}
		return null;
	}

	private function notifyFlagshipOfRepairShortfall(Player $player, int $cost, int $opStart): void {
		$flagshipPlayerID = $player->getAlliance()->getFlagshipPlayerID();
		if ($flagshipPlayerID === $this->repairNoticeRecipient) {
			return; // only send the message once
		}

		debug('Insufficient funds for repair. Holding position.');
		$message = 'My ship needs ' . number_format($cost) . ' credits for repairs. '
			. 'I am holding position in ' . $player->getSector()->getBBLink() . ' until the alliance bank can cover the cost.';
		$player->sendMessage(
			receiverPlayerID: $flagshipPlayerID,
			messageTypeID: MSG_PLAYER,
			message: $message,
			canBeIgnored: false,
			expires: $opStart + NpcRaiders::ACTIVE_OP_SECONDS,
		);
		$this->repairNoticeRecipient = $flagshipPlayerID;
	}

}
