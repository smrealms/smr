<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Override;
use Smr\Account;
use Smr\Database;
use Smr\Page\AccountPageProcessor;
use Smr\Request;

class NpcManageAddAccountProcessor extends AccountPageProcessor {

	public function __construct(
		private readonly int $selectedGameID,
	) {}

	#[Override]
	public function build(Account $account): never {
		// Add a new NPC account
		$login = Request::get('npc_login');
		$email = $login . '@smrealms.de';
		$npcAccount = Account::createAccount($login, '', $email, 0, 0, veteranForced: true);
		$npcAccount->setValidated(true);
		$npcAccount->update();

		$db = Database::getInstance();
		$db->insert('npc_accounts', [
			'account_id' => $npcAccount->getAccountID(),
			'default_player_name' => Request::get('default_player_name'),
			'default_alliance_name' => Request::get('default_alliance'),
		]);

		new NpcManage($this->selectedGameID)->go();
	}

}
