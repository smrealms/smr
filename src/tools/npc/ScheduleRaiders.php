<?php declare(strict_types=1);

namespace Smr\Npc;

use Override;

class ScheduleRaiders implements ScheduleInterface {

	private const int INTERVAL_SECONDS = 60;

	#[Override]
	public function nextDelaySeconds(): float {
		return self::INTERVAL_SECONDS;
	}

	#[Override]
	public function type(): NpcType {
		return NpcType::Raider;
	}

	#[Override]
	public function maxConcurrent(): ?int {
		return null;
	}

	#[Override]
	public function selectCandidates(): iterable {
		// Don't start up NPCs that have too few turns to meaningfully act.
		$readyRaiders = NpcRaiders::activeOperations(
			now: time(),
			minimumTurns: IFloor(1.5 * NPC_LOW_TURNS),
		);
		return array_keys($readyRaiders);
	}

}
