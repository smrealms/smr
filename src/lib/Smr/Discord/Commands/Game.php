<?php declare(strict_types=1);

namespace Smr\Discord\Commands;

use Override;
use Smr\Discord\DatabaseCommand;

class Game extends DatabaseCommand {

	#[Override]
	public function name(): string {
		return 'game';
	}

	#[Override]
	public function description(): string {
		return 'Get name of game linked to this channel';
	}

	#[Override]
	public function databaseResponse(string ...$args): array {
		$gameName = $this->player->getGame()->getDisplayName();
		return ['I am linked to game `' . $gameName . '` in this channel.'];
	}

}
