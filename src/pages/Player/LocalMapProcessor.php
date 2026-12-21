<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

class LocalMapProcessor extends PlayerPageProcessor {

	/**
	 * @param 'Expand'|'Shrink' $zoomDir
	 */
	public function __construct(
		private readonly string $zoomDir,
	) {}

	#[Override]
	public function build(Player $player): never {
		if ($this->zoomDir === 'Shrink') {
			$player->decreaseZoom(1);
		} elseif ($this->zoomDir === 'Expand') {
			$player->increaseZoom(1);
		}

		new LocalMap()->go();
	}

}
