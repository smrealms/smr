<?php declare(strict_types=1);

namespace Smr\Npc;

use Smr\Alliance;
use Smr\Combat\NormalCombatantInterface;
use Smr\Database;
use Smr\Player;
use Smr\RowLockMode;
use Smr\Sector;
use Smr\Ship;

final class NpcRaiders {

	public const int ACTIVE_OP_SECONDS = 7200; // 2 hours

	/**
	 * Synchronize NPC alliance op responses according to their roles.
	 */
	public static function syncOpResponses(Alliance $alliance): void {
		$db = Database::getInstance();
		$db->transaction(static function() use ($db, $alliance): void {
			$dbResult = $db->select(
				'alliance_has_op',
				$alliance->SQLID,
				['time'],
				lock: RowLockMode::Update,
			);
			if (!$dbResult->hasRecord()) {
				return;
			}

			// NPC responses are automatic. Leave every human response unchanged.
			$db->write(
				'DELETE response FROM alliance_has_op_response AS response
				JOIN player USING (player_id, game_id)
				WHERE response.game_id = :game_id
					AND response.alliance_id = :alliance_id
					AND player.npc = \'TRUE\'',
				$alliance->SQLID,
			);
			$db->write(
				'INSERT INTO alliance_has_op_response (alliance_id, game_id, player_id, response)
				SELECT player.alliance_id, player.game_id, player.player_id,
					CASE npc_players.npc_type
						WHEN :trader THEN \'NO\'
						WHEN :sleeper THEN \'MAYBE\'
						WHEN :raider THEN \'YES\'
					END
				FROM npc_players
				JOIN player USING (player_id, game_id)
				JOIN alliance USING (game_id, alliance_id)
				WHERE player.game_id = :game_id
					AND player.alliance_id = :alliance_id
					AND player.npc = \'TRUE\'
					AND npc_players.active = \'TRUE\'
					AND alliance.flagship_player_id > 0',
				[
					...$alliance->SQLID,
					'trader' => NpcType::Trader->value,
					'sleeper' => NpcType::Sleeper->value,
					'raider' => NpcType::Raider->value,
				],
			);
		});
	}

	/**
	 * @phpstan-impure
	 * @return array<int, int> Operation start timestamps keyed by Raider player ID in dispatch order.
	 */
	public static function activeOperations(
		int $now,
		?int $playerID = null,
		?int $minimumTurns = null,
	): array {
		$db = Database::getInstance();
		$dbResult = $db->read(
			'SELECT player.*, op.time AS op_start
			FROM npc_players
			JOIN player USING (player_id, game_id)
			JOIN game USING (game_id)
			JOIN alliance USING (game_id, alliance_id)
			JOIN alliance_has_op AS op USING (game_id, alliance_id)
			WHERE npc_players.active = \'TRUE\'
				AND npc_players.npc_type = :npc_type
				AND player.npc = \'TRUE\'
				AND game.start_time < :now AND game.end_time > :now
				AND alliance.flagship_player_id > 0
				AND op.time <= :now AND op.time > :cutoff
				AND (:player_id IS NULL OR player.player_id = :player_id)
			ORDER BY player.last_turn_update, player.player_id',
			[
				'npc_type' => NpcType::Raider->value,
				'now' => $now,
				'cutoff' => $now - self::ACTIVE_OP_SECONDS,
				'player_id' => $playerID,
			],
		);
		$opStarts = [];
		foreach ($dbResult->records() as $record) {
			$playerID = $record->getInt('player_id');
			if ($minimumTurns !== null) {
				// Skip NPCs below the minimum turn limit
				$player = Player::getPlayer($playerID, dbRecord: $record);
				if ($player->getTurnsAtTime($now) < $minimumTurns) {
					continue;
				}
			}
			$opStarts[$record->getInt('player_id')] = $record->getInt('op_start');
		}
		return $opStarts;
	}

	/**
	 * @return NormalCombatantInterface<Ship>|null
	 */
	public static function recentAttackTarget(Player $player, int $opStart): ?NormalCombatantInterface {
		$db = Database::getInstance();
		// Get the most recent event among all active port/planet attacks
		$dbResult = $db->read(
			'SELECT sector_id, time, \'PORT\' AS target_type
			FROM player_attacks_port
			WHERE game_id = :game_id AND player_id = :player_id AND time >= :op_start
			UNION ALL
			SELECT sector_id, time, \'PLANET\' AS target_type
			FROM player_attacks_planet
			WHERE game_id = :game_id AND player_id = :player_id AND time >= :op_start
			ORDER BY time DESC, sector_id, target_type
			LIMIT 1',
			[
				'game_id' => $player->getGameID(),
				'player_id' => $player->getPlayerID(),
				'op_start' => $opStart,
			],
		);
		if (!$dbResult->hasRecord()) {
			return null;
		}

		$record = $dbResult->record();
		$sector = Sector::getSector(gameID: $player->getGameID(), sectorID: $record->getInt('sector_id'));

		// Return a port if it hasn't been busted yet
		if ($record->getString('target_type') === 'PORT') {
			$port = $sector->getPortOrNull();
			return $port !== null && !$port->isBusted() ? $port : null;
		}

		// Return a planet if it hasn't been busted yet and is NPC-owned
		$planet = $sector->getPlanet();
		if ($planet->isBusted() || !$planet->hasOwner()) {
			return null;
		}
		$owner = $planet->getOwner();
		return $owner->isNPC() && !$owner->sameAlliance($player) ? $planet : null;
	}

	/**
	 * Return true when the target's estimated maximum damage in one round
	 * exceeds the ship's remaining defenses.
	 *
	 * @param NormalCombatantInterface<Ship> $target
	 */
	public static function isTargetLethal(Ship $ship, NormalCombatantInterface $target): bool {
		$maxDamage = 0;
		foreach ($target->getWeapons() as $weapon) {
			$damage = $weapon->getModifiedDamageAgainstTarget(shooter: $target, target: $ship);
			// Assume the worst
			$maxDamage += max($damage->shieldDamage, $damage->armourDamage);
		}
		if ($target->hasCDs()) {
			$damage = $target->createCombatDrones()->getModifiedDamageAgainstTarget(
				shooter: $target,
				target: $ship,
			);
			$maxDamage += max($damage->shieldDamage, $damage->armourDamage);
		}

		return $maxDamage > $ship->getDefense();
	}

}
