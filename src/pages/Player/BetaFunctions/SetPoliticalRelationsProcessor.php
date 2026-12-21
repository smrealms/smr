<?php declare(strict_types=1);

namespace Smr\Pages\Player\BetaFunctions;

use Override;
use Smr\Database;
use Smr\Player;
use Smr\Request;

class SetPoliticalRelationsProcessor extends BetaFunctionsPageProcessor {

	#[Override]
	public function buildBetaFunctionsProcessor(Player $player): void {
		$amount = Request::getInt('amount');
		$race = Request::getInt('race');
		if ($player->getRaceID() === $race) {
			create_error('You cannot change race relations with your own race.');
		}
		$db = Database::getInstance();
		$db->update(
			'race_has_relation',
			['relation' => $amount],
			[
				'race_id_1' => $player->getRaceID(),
				'race_id_2' => $race,
				'game_id' => $player->getGameID(),
			],
		);
		$db->update(
			'race_has_relation',
			['relation' => $amount],
			[
				'race_id_1' => $race,
				'race_id_2' => $player->getRaceID(),
				'game_id' => $player->getGameID(),
			],
		);
	}

}
