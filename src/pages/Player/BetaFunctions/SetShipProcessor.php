<?php declare(strict_types=1);

namespace Smr\Pages\Player\BetaFunctions;

use Override;
use Smr\Player;
use Smr\Request;

class SetShipProcessor extends BetaFunctionsPageProcessor {

	private const array RESTRICTED = [
		SHIP_TYPE_SLAYER,
		SHIP_TYPE_DEMONICA,
		SHIP_TYPE_SMS,
	];

	#[Override]
	public function buildBetaFunctionsProcessor(Player $player): void {
		$ship = $player->getShip();
		$shipTypeID = Request::getInt('ship_type_id');
		if (in_array($shipTypeID, self::RESTRICTED, true)) {
			create_error('This ship is too powerful, even for beta!');
		}
		// assign the new ship
		$ship->setTypeID($shipTypeID);
		$ship->setHardwareToMax();
	}

}
