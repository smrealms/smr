<?php declare(strict_types=1);

namespace Smr\Npc;

interface ScheduleInterface {

	/**
	 * Return the delay from now until the next dispatch attempt. The driver
	 * asks at startup and after each attempt.
	 */
	public function nextDelaySeconds(): float;

	public function type(): NpcType;

	/**
	 * Return null for no schedule-specific limit.
	 */
	public function maxConcurrent(): ?int;

	/**
	 * Yield eligible player IDs in dispatch order. The driver calls this once
	 * it has capacity and closes the scheduler's database connection afterward.
	 *
	 * @return iterable<int>
	 */
	public function selectCandidates(): iterable;

}
