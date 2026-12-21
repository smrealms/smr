<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Override;
use Smr\Account;
use Smr\Page\AccountPageProcessor;
use Smr\Request;

class ManagePostEditorsSelectProcessor extends AccountPageProcessor {

	#[Override]
	public function build(Account $account): never {
		$selectedGameID = Request::getInt('selected_game_id');
		new ManagePostEditors($selectedGameID)->go();
	}

}
