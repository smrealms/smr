<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

class NewbieWarningProcessor extends PlayerPageProcessor {

	public function __construct() {
		$this->skipRedirect = true;
	}

	#[Override]
	public function build(Player $player): never {
		$player->setNewbieWarning(false);
		new NewbieWarning()->go();
	}

}
