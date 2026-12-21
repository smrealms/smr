<?php declare(strict_types=1);

namespace Smr\Pages\Player\BetaFunctions;

use Override;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

abstract class BetaFunctionsPageProcessor extends PlayerPageProcessor {

	abstract protected function buildBetaFunctionsProcessor(Player $player): void;

	#[Override]
	public function build(Player $player): never {
		$this->buildBetaFunctionsProcessor($player);

		new BetaFunctions()->go();
	}

}
