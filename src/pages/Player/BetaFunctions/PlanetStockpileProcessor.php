<?php declare(strict_types=1);

namespace Smr\Pages\Player\BetaFunctions;

use Override;
use Smr\Planet;
use Smr\Player;
use Smr\TradeGood;

class PlanetStockpileProcessor extends BetaFunctionsPageProcessor {

	#[Override]
	public function buildBetaFunctionsProcessor(Player $player): void {
		$planet = $player->getSector()->getPlanet();
		foreach (TradeGood::getAllIDs() as $goodID) {
			$planet->setStockpile($goodID, Planet::MAX_STOCKPILE);
		}
	}

}
