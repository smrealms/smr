<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\HardwareType;
use Smr\Location;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\ShipType;
use Smr\Template;

class ShopShip extends PlayerPage {

	public function __construct(
		private readonly int $locationID,
		private readonly ?int $shipTypeID = null,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$location = Location::getLocation($player->getGameID(), $this->locationID);
		$template->pageTopic = $location->getName();

		$shipsSold = $location->getShipsSold();

		// Move any locked ships to a separate array so that they can't be bought.
		$game = $player->getGame();
		$shipsUnavailable = [];
		foreach ($shipsSold as $shipTypeID => $shipType) {
			if ($shipType->isLockedForPurchase($game)) {
				$shipsUnavailable[] = [
					'Name' => $shipType->getName(),
					'TimeUntilUnlock' => $game->timeUntilShipUnlock(),
				];
				unset($shipsSold[$shipTypeID]); // remove from available ships
			}
		}

		$shipsSoldHREF = [];
		foreach (array_keys($shipsSold) as $shipTypeID) {
			$page = new self($this->locationID, $shipTypeID);
			$shipsSoldHREF[$shipTypeID] = $page->href();
		}

		if ($this->shipTypeID !== null) {
			$ship = $player->getShip();
			$compareShip = ShipType::get($this->shipTypeID);

			$shipDiffs = [];
			foreach (HardwareType::getAll() as $hardwareTypeID => $hardware) {
				$shipDiffs[$hardware->name] = [
					'Old' => $ship->getType()->getMaxHardware($hardwareTypeID),
					'New' => $compareShip->getMaxHardware($hardwareTypeID),
				];
			}
			$shipDiffs['Hardpoints'] = [
				'Old' => $ship->getHardpoints(),
				'New' => $compareShip->getHardpoints(),
			];
			$shipDiffs['Speed'] = [
				'Old' => $ship->getRealSpeed(),
				'New' => $compareShip->getSpeed() * $player->getGame()->getGameSpeed(),
			];
			$shipDiffs['Turns'] = [
				'Old' => $player->getTurns(),
				'New' => round($player->getTurns() * $compareShip->getSpeed() / $ship->getType()->getSpeed()),
			];

			$buyHREF = new ShopShipProcessor($this->shipTypeID)->href();

			$tradeInValue = $ship->getRefundValue();
			$totalCost = $ship->getCostToUpgrade($compareShip->getTypeID());
		} else {
			$compareShip = null;
			$shipDiffs = null;
			$buyHREF = null;
			$tradeInValue = null;
			$totalCost = null;
		}

		$template->pageRenderer = fn() => ShopShipRenderer::render(
			ShipsUnavailable: $shipsUnavailable,
			ShipsSold: $shipsSold,
			ShipsSoldHREF: $shipsSoldHREF,
			ShipDiffs: $shipDiffs,
			BuyHREF: $buyHREF,
			CompareShip: $compareShip,
			TradeInValue: $tradeInValue,
			TotalCost: $totalCost,
			ThisShip: $player->getShip(),
		);
	}

}
