<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;
use Smr\Request;

class AllianceOpResponseProcessor extends PlayerPageProcessor {

	public function __construct(
		private readonly int $allianceID,
	) {}

	#[Override]
	public function build(Player $player): never {
		$response = strtoupper(Request::get('op_response'));

		$db = Database::getInstance();
		$db->replace('alliance_has_op_response', [
			'alliance_id' => $this->allianceID,
			'game_id' => $player->getGameID(),
			'player_id' => $player->getPlayerID(),
			'response' => $response,
		]);

		new AllianceMotd($this->allianceID)->go();
	}

}
