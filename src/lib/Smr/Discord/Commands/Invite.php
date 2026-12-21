<?php declare(strict_types=1);

namespace Smr\Discord\Commands;

use Discord\DiscordCommandClient;
use Override;
use Smr\Discord\Command;

class Invite extends Command {

	public function __construct(protected DiscordCommandClient $client) {}

	#[Override]
	public function name(): string {
		return 'invite';
	}

	#[Override]
	public function description(): string {
		return 'Invite Autopilot to join your server!';
	}

	#[Override]
	public function response(string ...$args): array {
		return [
			$this->client->username . ' can be invited to join your server! Just click this link and select your server:',
			'<https://discordapp.com/oauth2/authorize?&client_id=' . $this->client->id . '&scope=bot&permissions=0>',
			'',
			'NOTE: you must have manager permissions to perform this action.',
		];
	}

}
