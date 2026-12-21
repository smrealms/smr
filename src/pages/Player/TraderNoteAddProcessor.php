<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;
use Smr\Request;

class TraderNoteAddProcessor extends PlayerPageProcessor {

	#[Override]
	public function build(Player $player): never {
		// Adds a new note into the database
		$note = Request::get('note');
		if (strlen($note) > 1000) {
			create_error('Note cannot be longer than 1000 characters.');
		}

		$db = Database::getInstance();
		$db->insert('player_has_notes', [
			'player_id' => $player->getPlayerID(),
			'game_id' => $player->getGameID(),
			'note' => $db->escapeObject($note, true),
		]);

		new TraderStatus()->go();
	}

}
