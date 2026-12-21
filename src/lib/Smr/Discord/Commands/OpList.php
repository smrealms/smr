<?php declare(strict_types=1);

namespace Smr\Discord\Commands;

use Override;
use Smr\Discord\DatabaseCommand;

require_once(TOOLS . 'chat_helpers/channel_msg_op_list.php');

class OpList extends DatabaseCommand {

	#[Override]
	public function name(): string {
		return 'list';
	}

	#[Override]
	public function description(): string {
		return 'Get the op attendee list';
	}

	#[Override]
	public function databaseResponse(string ...$args): array {
		// print list of attendees
		return shared_channel_msg_op_list($this->player);
	}

}
