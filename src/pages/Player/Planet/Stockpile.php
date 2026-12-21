<?php declare(strict_types=1);

namespace Smr\Pages\Player\Planet;

use Override;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Template;
use Smr\TradeGood;

class Stockpile extends PlanetPage {

	use ReusableTrait;
	#[Override]
	protected function buildPlanetPage(Player $player, Template $template): void {
		$planet = $player->getSectorPlanet();
		$ship = $player->getShip();

		$goodInfo = [];
		foreach (TradeGood::getAll() as $goodID => $good) {
			if (!$ship->hasCargo($goodID) && !$planet->hasStockpile($goodID)) {
				continue;
			}

			$page = new StockpileProcessor($goodID);

			$goodInfo[$goodID] = [
				'Name' => $good->name,
				'ImageHTML' => $good->getImageHTML(),
				'ShipAmount' => $ship->getCargo($goodID),
				'PlanetAmount' => $planet->getStockpile($goodID),
				'DefaultAmount' => min($ship->getCargo($goodID), $planet->getRemainingStockpile($goodID)),
				'Page' => $page,
			];
		}

		$template->pageRenderer = fn() => StockpileRenderer::render(
			GoodInfo: $goodInfo,
		);
	}

}
