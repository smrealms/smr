<?php declare(strict_types=1);

namespace Smr\Npc;

use Override;
use Smr\Database;
use Smr\Player;

class ScheduleTraders implements ScheduleInterface {

	private const int INTERVAL_SECONDS = 3600; // 1 hour
	protected const ?int MAX_CONCURRENT = 2;

	#[Override]
	public function nextDelaySeconds(): float {
		// Realign each timer to the interval so players can plan around dispatch times.
		$delay = self::INTERVAL_SECONDS - time() % self::INTERVAL_SECONDS;
		error_log('Scheduling next Trader dispatch in ' . $delay . ' seconds');
		return $delay;
	}

	#[Override]
	public function type(): NpcType {
		return NpcType::Trader;
	}

	#[Override]
	public function maxConcurrent(): ?int {
		return static::MAX_CONCURRENT;
	}

	#[Override]
	public function selectCandidates(): iterable {
		// Order by the last turn update as a proxy for available turns.
		$now = time();
		$result = Database::getInstance()->read(
			'SELECT player.*
			FROM npc_players
			JOIN game USING(game_id)
			JOIN player USING(player_id)
			WHERE npc_players.npc_type = :npc_type AND npc_players.active = \'TRUE\' AND player.npc = \'TRUE\'
				AND game.start_time < :now AND game.end_time > :now
			ORDER BY player.last_turn_update, npc_players.player_id',
			['npc_type' => $this->type()->value, 'now' => $now],
		);
		foreach ($result->records() as $record) {
			$playerID = $record->getInt('player_id');
			$player = Player::getPlayer($playerID, dbRecord: $record);
			if ($this->isEligible($player, $now)) {
				yield $playerID;
			}
		}
	}

	protected function isEligible(Player $player, int $now): bool {
		return NpcActor::getNpcGalaxyID($player) === null && self::canStart($player, $now);
	}

	public static function canStart(Player $player, int $now): bool {
		$turnsRequired = rand($player->getMaxTurns() / 2, $player->getMaxTurns());
		$currentTurns = $player->getTurnsAtTime($now);
		return $currentTurns > $turnsRequired || $player->canFight();
	}

}
