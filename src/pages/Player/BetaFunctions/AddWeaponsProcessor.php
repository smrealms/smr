<?php declare(strict_types=1);

namespace Smr\Pages\Player\BetaFunctions;

use Override;
use Smr\Combat\Weapon\Weapon;
use Smr\Player;
use Smr\Request;

class AddWeaponsProcessor extends BetaFunctionsPageProcessor {

	#[Override]
	public function buildBetaFunctionsProcessor(Player $player): void {
		$ship = $player->getShip();
		$weapon = Weapon::getWeapon(Request::getInt('weapon_id'));
		$amount = Request::getInt('amount');
		for ($i = 0; $i < $amount; $i++) {
			$ship->addWeapon($weapon);
		}
	}

}
