<?php declare(strict_types=1);

namespace Smr\Pages\Player\BetaFunctions;

use Override;
use Smr\Player;

class AddMoneyProcessor extends BetaFunctionsPageProcessor {

	#[Override]
	public function buildBetaFunctionsProcessor(Player $player): void {
		$player->setCredits(50000000);
	}

}
