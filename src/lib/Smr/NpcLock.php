<?php declare(strict_types=1);

namespace Smr;

use Exception;

/**
 * Manages server-wide MySQL locks for NPC workers.
 */
class NpcLock {

	private const string LOCK_NAME = 'CONCAT(\'npc\', :player_id)';

	/**
	 * @param callable(): void $operation
	 * @return bool Whether the lock was acquired and the operation ran
	 */
	public static function withLock(
		int $playerID,
		callable $operation,
		int $timeout = 0, // in seconds
	): bool {
		$db = Database::getInstance();
		$dbResult = $db->read(
			'SELECT GET_LOCK(' . self::LOCK_NAME . ', ' . $timeout . ') AS acquired',
			['player_id' => $playerID],
		);
		$acquired = $dbResult->record()->getNullableInt('acquired');
		if ($acquired === null) {
			throw new Exception('Error during NpcLock query for player ' . $playerID);
		}
		if ($acquired !== 1) {
			return false;
		}

		try {
			$operation();
		} finally {
			$db->read(
				'SELECT RELEASE_LOCK(' . self::LOCK_NAME . ')',
				['player_id' => $playerID],
			);
		}

		return true;
	}

	public static function isLocked(int $playerID): bool {
		$result = Database::getInstance()->read(
			'SELECT IS_USED_LOCK(' . self::LOCK_NAME . ') AS owner',
			['player_id' => $playerID],
		);
		return $result->record()->getNullableInt('owner') !== null;
	}

}
