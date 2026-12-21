<?php declare(strict_types=1);

namespace Smr\Npc;

use Override;
use Smr\Player;

class ScheduleNpcGalaxyTraders extends ScheduleTraders {

	private const int INTERVAL_SECONDS = 300; // 5 minutes
	protected const ?int MAX_CONCURRENT = null;

	#[Override]
	public function nextDelaySeconds(): float {
		return self::INTERVAL_SECONDS;
	}

	#[Override]
	protected function isEligible(Player $player, int $now): bool {
		return NpcActor::getNpcGalaxyID($player) !== null
			&& $player->getTurnsAtTime($now) >= $player->getMaxTurns();
	}

}
