<?php declare(strict_types=1);

namespace Smr\Discord\Commands;

use Override;
use Smr\Discord\DatabaseCommand;

require_once(TOOLS . 'chat_helpers/channel_msg_money.php');

class Money extends DatabaseCommand {

	#[Override]
	public function name(): string {
		return 'money';
	}

	#[Override]
	public function description(): string {
		return 'Get alliance financial status';
	}

	#[Override]
	public function databaseResponse(string ...$args): array {
		return shared_channel_msg_money($this->player);
	}

}
