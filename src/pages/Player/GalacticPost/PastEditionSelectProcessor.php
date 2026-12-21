<?php declare(strict_types=1);

namespace Smr\Pages\Player\GalacticPost;

use Override;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;
use Smr\Request;

class PastEditionSelectProcessor extends PlayerPageProcessor {

	#[Override]
	public function build(Player $player): never {
		$selectedGameID = Request::getInt('selected_game_id');
		new PastEditionSelect($selectedGameID)->go();
	}

}
