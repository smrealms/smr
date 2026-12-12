<?php declare(strict_types=1);

namespace Smr\Npc;

use Smr\Database;

class ScheduleTraders implements ScheduleInterface {

	private const int INTERVAL_SECONDS = 3600; // 1 hour
	private const int MAX_CONCURRENT = 2;

	public function nextDelaySeconds(): float {
		// Realign each timer to the interval so players can plan around dispatch times.
		$delay = self::INTERVAL_SECONDS - time() % self::INTERVAL_SECONDS;
		error_log('Scheduling next Trader dispatch in ' . $delay . ' seconds');
		return $delay;
	}

	public function type(): NpcType {
		return NpcType::Trader;
	}

	public function maxConcurrent(): int {
		return self::MAX_CONCURRENT;
	}

	public function selectCandidates(): iterable {
		// Order by the last turn update as a proxy for available turns.
		$result = Database::getInstance()->read(
			'SELECT npc_players.player_id
			FROM npc_players
			JOIN game USING(game_id)
			JOIN player USING(player_id)
			WHERE npc_players.npc_type = :npc_type AND npc_players.active = \'TRUE\' AND player.npc = \'TRUE\'
				AND game.start_time < :now AND game.end_time > :now
			ORDER BY player.last_turn_update, npc_players.player_id',
			['npc_type' => $this->type()->value, 'now' => time()],
		);
		foreach ($result->records() as $record) {
			yield $record->getInt('player_id');
		}
	}

}
