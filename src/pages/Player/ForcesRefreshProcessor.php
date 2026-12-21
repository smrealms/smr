<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Force;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

class ForcesRefreshProcessor extends PlayerPageProcessor {

	public function __construct(
		private readonly int $ownerPlayerID,
	) {}

	#[Override]
	public function build(Player $player): never {
		$forces = Force::getForce($player->getGameID(), $player->getSectorID(), $this->ownerPlayerID);

		$forces->updateExpire();

		new CurrentSector()->go();
	}

}
