<?php declare(strict_types=1);

namespace Smr\Npc;

class ScheduleRaiders implements ScheduleInterface {

	private const int INTERVAL_SECONDS = 60;

	public function nextDelaySeconds(): float {
		return self::INTERVAL_SECONDS;
	}

	public function type(): NpcType {
		return NpcType::Raider;
	}

	public function maxConcurrent(): ?int {
		return null;
	}

	public function selectCandidates(): iterable {
		return array_keys(NpcRaiders::activeOperations(time()));
	}

}
