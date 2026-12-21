<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class AttackPortConfirm extends PlayerPage {

	#[Override]
	public function build(Player $player, Template $template): void {
		$sector = $player->getSector();

		$port = $sector->getPortOrNull();
		if ($port === null) {
			create_error('This sector does not have a port.');
		}

		if ($port->isBusted()) {
			new AttackPort($sector->getSectorID())->go();
		}

		$template->pageTopic = 'Port Raid: Sector #' . $port->getSectorID();

		$eligibleAttackers = $sector->getFightingTradersAgainstPort($player, $port, allEligible: true);

		$template->pageRenderer = fn() => AttackPortConfirmRenderer::render(
			PortAttackHREF: new AttackPortProcessor()->href(),
			Port: $port,
			EligibleAttackers: $eligibleAttackers,
			ThisPlayer: $player,
		);
	}

}
