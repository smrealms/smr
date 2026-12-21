<?php declare(strict_types=1);

namespace Smr\Discord;

use Override;
use Smr\Database;
use Smr\Player;

/**
 * Use for any discord commands that require a database connection.
 */
abstract class DatabaseCommand extends Command {

	/**
	 * Player associated with the Discord user that invoked the command.
	 */
	protected Player $player;

	/**
	 * Constructs a textual response to a DatabaseCommand invocation.
	 *
	 * @return array<string>
	 */
	abstract public function databaseResponse(string ...$args): array;

	/**
	 * Wrapper to properly handle a DatabaseCommand response.
	 */
	#[Override]
	final public function response(string ...$args): array {
		try {
			$link = new PlayerLink($this->message);
			$this->player = $link->player;
			return $this->databaseResponse(...$args);
		} finally {
			// Treat each command as a fresh invocation. Cached game data can
			// become stale and the database connection can time out between commands.
			clearCaches();
			Database::resetInstance();
		}
	}

}
