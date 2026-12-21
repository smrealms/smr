<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

class NewbieLeaveProcessor extends PlayerPageProcessor {

	#[Override]
	public function build(Player $player): never {
		$player->setNewbieTurns(0);
		$player->setNewbieWarning(false);

		$player->log(LOG_TYPE_MOVEMENT, 'Player drops newbie turns.');
		new CurrentSector()->go();
	}

}
