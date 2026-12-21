<?php declare(strict_types=1);

namespace Smr\Discord\Commands;

use Override;
use Smr\Discord\DatabaseCommand;

require_once(TOOLS . 'chat_helpers/channel_msg_seedlist.php');

class SeedlistAdd extends DatabaseCommand {

	#[Override]
	public function name(): string {
		return 'add';
	}

	#[Override]
	public function description(): string {
		return 'Add space-delimited list of sectors to the seedlist';
	}

	#[Override]
	public function usage(): string {
		return '[sectors]';
	}

	#[Override]
	public function databaseResponse(string ...$args): array {
		// add sectors to the seedlist
		return shared_channel_msg_seedlist_add($this->player, $args);
	}

}
