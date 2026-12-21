<?php declare(strict_types=1);

namespace Smr\Pages\Player\Planet;

use Override;
use Smr\Globals;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

class KickProcessor extends PlayerPageProcessor {

	public function __construct(
		private readonly int $kickPlayerID,
	) {}

	#[Override]
	public function build(Player $player): never {
		if (!$player->isLandedOnPlanet()) {
			create_error('You are not on a planet!');
		}
		$planet = $player->getSectorPlanet();

		$planetPlayer = Player::getPlayer($this->kickPlayerID);
		$owner = $planet->getOwner();
		if ($owner->getAllianceID() !== $player->getAllianceID()) {
			create_error('You can not kick someone off a planet your alliance does not own!');
		}
		$message = 'You have been kicked from ' . $planet->getDisplayName() . ' in ' . Globals::getSectorBBLink($player->getSectorID());
		$player->sendMessage(
			receiverPlayerID: $planetPlayer->getPlayerID(),
			messageTypeID: MSG_PLAYER,
			message: $message,
			canBeIgnored: false,
		);

		$planetPlayer->setLandedOnPlanet(false);
		$planetPlayer->update();

		new Main()->go();
	}

}
