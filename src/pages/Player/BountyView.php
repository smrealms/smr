<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class BountyView extends PlayerPage {

	public function __construct(
		private readonly int $otherPlayerID,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$bountyPlayer = Player::getPlayer($this->otherPlayerID);
		$template->pageTopic = 'Viewing Bounties';
		$template->pageRenderer = fn() => BountyViewRenderer::render($bountyPlayer);
	}

}
