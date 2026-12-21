<?php declare(strict_types=1);

namespace Smr\Discord\Commands;

use Override;
use Smr\Discord\DatabaseCommand;

require_once(TOOLS . 'chat_helpers/channel_msg_seedlist.php');

class SeedlistDel extends DatabaseCommand {

	#[Override]
	public function name(): string {
		return 'del';
	}

	#[Override]
	public function description(): string {
		return 'Delete space-delimited list of sectors (or all sectors) from the seedlist';
	}

	#[Override]
	public function usage(): string {
		return '[sectors|all]';
	}

	#[Override]
	public function databaseResponse(string ...$args): array {
		// delete sectors from the seedlist
		return shared_channel_msg_seedlist_del($this->player, $args);
	}

}
