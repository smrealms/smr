<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Override;
use Smr\Account;
use Smr\Database;
use Smr\Page\AccountPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Template;

class AccountEdit extends AccountPage {

	use ReusableTrait;
	public function __construct(
		private readonly int $editAccountID,
	) {}

	#[Override]
	public function build(Account $account, Template $template): void {
		$db = Database::getInstance();

		$template->pageTopic = 'Edit Account';

		$account_id = $this->editAccountID;
		$curr_account = Account::getAccount($account_id);

		$editingPlayers = [];
		$dbResult = $db->select('player', $curr_account->SQLID, orderBy: ['game_id']);
		foreach ($dbResult->records() as $dbRecord) {
			$editingPlayers[] = Player::getPlayer($dbRecord->getInt('player_id'), dbRecord: $dbRecord);
		}

		$banReasons = [];
		$dbResult = $db->select('closing_reason');
		foreach ($dbResult->records() as $dbRecord) {
			$reason = $dbRecord->getString('reason');
			if (strlen($reason) > 61) {
				$reason = substr($reason, 0, 61) . '...';
			}
			$banReasons[$dbRecord->getInt('reason_id')] = $reason;
		}

		$closingHistory = [];
		$dbResult = $db->select(
			'account_has_closing_history',
			$curr_account->SQLID,
			orderBy: ['time'],
			order: ['DESC'],
		);
		foreach ($dbResult->records() as $dbRecord) {
			// if an admin did it we get his/her name
			$admin_id = $dbRecord->getInt('admin_id');
			if ($admin_id > 0) {
				$admin = Account::getAccount($admin_id)->getLogin();
			} else {
				$admin = 'System';
			}
			$closingHistory[] = [
				'Time' => $dbRecord->getInt('time'),
				'Action' => $dbRecord->getString('action'),
				'AdminName' => $admin,
			];
		}

		$dbResult = $db->select('account_exceptions', [
			'account_id' => $curr_account->getAccountID(),
		]);
		if ($dbResult->hasRecord()) {
			$exception = $dbResult->record()->getString('reason');
		} else {
			$exception = null;
		}

		$recentIPs = [];
		$dbResult = $db->select(
			'account_has_ip',
			$curr_account->SQLID,
			['ip', 'time', 'host'],
			orderBy: ['time'],
			order: ['DESC'],
		);
		foreach ($dbResult->records() as $dbRecord) {
			$recentIPs[] = [
				'IP' => $dbRecord->getString('ip'),
				'Time' => $dbRecord->getInt('time'),
				'Host' => $dbRecord->getString('host'),
			];
		}

		$template->pageRenderer = fn() => AccountEditRenderer::render(
			EditingAccount: $curr_account,
			EditFormHREF: new AccountEditProcessor($account_id)->href(),
			ResetFormHREF: new AccountEditSearch()->href(),
			EditingPlayers: $editingPlayers,
			Disabled: $curr_account->isDisabled(),
			BanReasons: $banReasons,
			ClosingHistory: $closingHistory,
			Exception: $exception,
			RecentIPs: $recentIPs,
			ThisAccount: $account,
		);
	}

}
