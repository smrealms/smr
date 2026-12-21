<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Page\PlayerPageProcessor;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Session;

class WeaponDisplayToggleProcessor extends PlayerPageProcessor {

	use ReusableTrait;

	#[Override]
	public function build(Player $player): never {
		$session = Session::getInstance();

		$player->setDisplayWeapons(!$player->isDisplayWeapons());
		// If this is called by ajax, we don't want to do any forwarding
		if ($session->ajax) {
			exit;
		}

		new CurrentSector()->go();
	}

}
