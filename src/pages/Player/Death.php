<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class Death extends PlayerPage {

	#[Override]
	public function build(Player $player, Template $template): void {
		$template->pageTopic = 'Death';
		$template->pageRenderer = DeathRenderer::render(...);
	}

}
