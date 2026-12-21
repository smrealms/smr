<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

class PlotCourseCancelProcessor extends PlayerPageProcessor {

	#[Override]
	public function build(Player $player): never {
		$player->deletePlottedCourse();

		new CurrentSector()->go();
	}

}
