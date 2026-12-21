<?php declare(strict_types=1);

namespace Smr\Pages\Player\Bar;

use Override;
use Smr\Epoch;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class BuyGalaxyMap extends PlayerPage {

	public function __construct(
		private readonly int $locationID,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$timeUntilMaps = $player->getGame()->getStartTime() + TIME_MAP_BUY_WAIT - Epoch::time();
		if ($timeUntilMaps > 0) {
			create_error('You cannot buy maps for another ' . format_time($timeUntilMaps) . '!');
		}

		$template->pageTopic = 'Buy Galaxy Maps';
		Menu::bar($this->locationID);

		$template->pageRenderer = fn() => BuyGalaxyMapRenderer::render(
			ThisPlayer: $player,
			BuyHREF: new BuyGalaxyMapProcessor($this->locationID)->href(),
		);
	}

}
