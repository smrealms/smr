<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class ExamineTrader extends PlayerPage {

	public function __construct(
		private readonly int $targetPlayerID,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		// Get the player we're attacking
		$targetPlayer = Player::getPlayer($this->targetPlayerID);

		if ($targetPlayer->isDead()) {
			$msg = '<span class="red bold">ERROR:</span> Target already dead.';
			new CurrentSector(message: $msg)->go();
		}

		$template->pageTopic = 'Examine Ship';

		$template->pageRenderer = fn() => ExamineTraderRenderer::render(
			TargetPlayer: $targetPlayer,
			NewbieKill: $targetPlayer->isNewbieCombatant($player),
			ThisPlayer: $player,
			ThisSector: $player->getSector(),
			ThisShip: $player->getShip(),
		);
	}

}
