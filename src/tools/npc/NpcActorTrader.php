<?php declare(strict_types=1);

namespace Smr\Npc;

use Exception;
use Override;
use Smr\Epoch;
use Smr\Force;
use Smr\Npc\Exceptions\AbandonTradeRoute;
use Smr\Npc\Exceptions\FinalAction;
use Smr\Npc\Exceptions\ForwardAction;
use Smr\Page\PlayerPageProcessor;
use Smr\Pages\Player\AttackForcesProcessor;
use Smr\Pages\Player\Bank\AllianceBankProcessor;
use Smr\Player;
use Smr\Routes\RouteIterator;
use Smr\TransactionType;

class NpcActorTrader extends NpcActor {

	public const float DEPOSIT_PROFITS_PERCENT = 50;

	/** @var array<\Smr\Routes\MultiplePortRoute> */
	private array $allTradeRoutes;
	private ?RouteIterator $tradeRoute = null;
	private ?int $startingCredits = null;
	private readonly ?int $npcGalaxyID;
	private ?PlayerPageProcessor $previousAction = null;

	public function __construct(Player $player) {
		parent::__construct($player);

		// Get NPC Galaxy (from alliance leader's planet)
		$this->npcGalaxyID = self::getNpcGalaxyID($player);

		// Initialize the trade route for this NPC (before acquiring sector lock)
		$this->allTradeRoutes = findRoutes($player, $this->npcGalaxyID);
		shuffle($this->allTradeRoutes); // randomize
		$this->changeRoute();
	}

	#[Override]
	protected function finishWork(Player $player): void {
		if ($this->hired && $this->startingCredits !== null) {
			// Give half earned profits to employer
			$profits = max(0, $player->getCredits() - $this->startingCredits);
			$deposit = IFloor($profits * (self::DEPOSIT_PROFITS_PERCENT / 100));
			debug('Giving ' . $deposit . ' credits to alliance');
			AllianceBankProcessor::doTransaction(
				action: 'Deposit',
				alliance: $player->getAlliance(),
				player: $player,
				message: 'Profits from trading',
				amount: $deposit,
			);
			$player->update();
		}
	}

	#[Override]
	protected function processNextAction(): never {
		$player = $this->refreshPlayer();
		// Before locking, extra sleep if we're trading at a port to make the
		// NPC more vulnerable.
		if (
			$this->tradeRoute?->getCurrentSectorID() === $player->getSectorID()
			&& !$player->hasPlottedCourse()
		) {
			sleepNPC($this->stopping);
		}

		$player = $this->lockPlayerSector($player);
		$action = $this->getNextAction($player);

		global $forwardedPage;
		if ($this->previousAction !== null
			&& objects_equal($action, $this->previousAction)
			&& !($forwardedPage instanceof AttackForcesProcessor)) {
			debug('We are executing the same action twice?', [
				'ForwardedPage' => $forwardedPage,
				'Action' => $action,
			]);
			if (!$player->canFight()) {
				// Only throw the exception if we have protection, otherwise let's hope
				// that the NPC will find its way to safety rather than dying in the open.
				throw new Exception('We are executing the same action twice?');
			}
		}
		$this->previousAction = $action;
		$this->executeAction($action, $player);
	}

	private function getNextAction(Player $player): PlayerPageProcessor {
		$player->updateTurns();

		if ($player->isDead()) {
			$this->processDeath($player);
			if (!ScheduleTraders::canStart($player, Epoch::time())) {
				throw new FinalAction();
			}

			// We died, we don't care what we were doing beforehand.
			// If we haven't started yet, let startWork handle reshipping.
			$this->previousAction = null;
			if ($this->started) {
				setupShip($player); // reship before continuing
			}
			$this->changeRoute(avoidPreviousPorts: true);
		}

		// Check stopping conditions
		if ($this->needsReturnToSafety()) {
			return $this->returnToSafety($player);
		}
		if ($this->actions >= NPC_MAX_ACTIONS) {
			debug('Reached maximum number of actions: ' . NPC_MAX_ACTIONS);
			return $this->returnToSafety($player);
		}
		if ($this->npcGalaxyID !== null && $player->getSector()->hasEnemyTraders($player)) {
			debug('Enemy trader in sector');
			return $this->returnToSafety($player);
		}
		if ($player->isUnderAttack()) {
			// We're under attack and need to plot course to safety.
			debug('Under Attack');
			return $this->returnToSafety($player);
		}
		if (!$this->hasMinimumTurns($player)) {
			// We're low on turns and need to plot course to safety.
			debug('Low Turns: ' . $player->getTurns());
			return $this->returnToSafety($player);
		}

		if ($this->startWork($player)) {
			$this->startingCredits = $player->getCredits();
		}

		if ($player->hasPlottedCourse()) {
			// We have a route to follow
			return $this->moveToNextSector($player);
		}
		if ($this->tradeRoute instanceof RouteIterator) {
			debug('Trade Route');

			$currentRoute = $this->tradeRoute->getCurrentRoute();
			$transaction = $this->tradeRoute->getCurrentTransaction();
			$targetSectorID = $this->tradeRoute->getCurrentSectorID();

			if ($targetSectorID !== $player->getSectorID()) {
				// We're not at the right port yet, let's plot to it.
				debug('Plot To ' . $transaction->value . ': ' . $targetSectorID);
				return plotToSector($player, $targetSectorID);
			}

			$port = $player->getSector()->getPortOrNull();
			if ($port === null || !$port->hasGood($currentRoute->getGoodID(), $transaction)) {
				debug('Trade route is no longer available at this port.');
				$this->changeRoute();
				throw new ForwardAction();
			}
			$tradeRestriction = $port->getTradeRestriction($player);
			if ($tradeRestriction !== false) {
				debug('We cannot trade at this port: ' . $tradeRestriction);
				$this->changeRoute();
				throw new ForwardAction();
			}

			if ($transaction === TransactionType::Buy && $player->getShip()->hasCargo()) {
				if ($player->getSector()->offersFederalProtection()) {
					debug('Cannot dump cargo in a federal sector. Changing trade route.');
					$this->changeRoute();
					throw new ForwardAction();
				}
				// We're here to buy, but we have cargo already
				debug('Dump Goods');
				return dumpCargo($player);
			}

			// Advance the route iterator for next action
			$this->tradeRoute->next();
			try {
				return tradeGoods($currentRoute->getGoodID(), $player, $port);
			} catch (AbandonTradeRoute $err) {
				debug('Abandoning current trade route: ' . $err->getMessage());
				$this->changeRoute();
				throw new ForwardAction();
			}
		}
		debug('No valid actions to take');
		return $this->returnToSafety($player);
	}

	#[Override]
	protected function moveToNextSector(Player $player): PlayerPageProcessor {
		$action = parent::moveToNextSector($player);
		// Before we move, lay forces if we're in our NPC galaxy
		if ($this->npcGalaxyID !== null) {
			$sector = $player->getSector();
			if ($this->npcGalaxyID === $sector->getGalaxyID() && !$sector->hasWarp()) {
				$force = Force::getForce($player->getGameID(), $sector->getSectorID(), $player->getPlayerID());
				$force->setForcesToMax();
				$force->setExpire($player->getGame()->getEndTime());
				$force->update();
			}
		}
		return $action;
	}

	private function changeRoute(bool $avoidPreviousPorts = false): void {
		// Remove any route from the pool of available routes if it contains any
		// the sectors in the current route (e.g. we died on it, don't return).
		if ($avoidPreviousPorts && $this->tradeRoute !== null) {
			$avoidSectorIDs = $this->tradeRoute->getEntireRoute()->getPortSectorIDs();
			foreach ($this->allTradeRoutes as $key => $route) {
				foreach ($avoidSectorIDs as $avoidSectorID) {
					if ($route->containsPort($avoidSectorID)) {
						unset($this->allTradeRoutes[$key]);
						break;
					}
				}
			}
		}

		if (count($this->allTradeRoutes) === 0) {
			$this->tradeRoute = null;
			return;
		}

		// Remove the picked route we chose so that we don't pick it again later.
		$route = array_pop($this->allTradeRoutes);

		debug('Switched route', $route);
		$this->tradeRoute = new RouteIterator($route);
	}

}
