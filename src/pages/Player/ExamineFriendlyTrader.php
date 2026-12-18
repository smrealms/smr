<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class ExamineFriendlyTrader extends PlayerPage {

	public function __construct(
		private readonly int $targetPlayerID,
	) {}

	public function build(Player $player, Template $template): void {
		$targetPlayer = Player::getPlayer($this->targetPlayerID);

		// Recheck the relationship and visibility in case an old link is used.
		if (!$player->traderMAPAlliance($targetPlayer)) {
			create_error('Target is no longer allied with you.');
		}
		$otherPlayers = $player->getSector()->getOtherTraders($player);
		if (
			$targetPlayer->isDead()
			|| $player->isLandedOnPlanet()
			|| !isset($otherPlayers[$this->targetPlayerID])
			|| !$player->canSee($targetPlayer)
		) {
			create_error('Target is no longer visible in this sector.');
		}

		$template->pageTopic = 'Examine Ship';
		$template->pageRenderer = fn() => ExamineFriendlyTraderRenderer::render(
			TargetPlayer: $targetPlayer,
			DisplayShipImages: $player->getAccount()->isDisplayShipImages(),
		);
	}

}
