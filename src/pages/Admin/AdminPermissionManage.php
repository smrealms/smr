<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Override;
use Smr\Account;
use Smr\AdminPermissions;
use Smr\Database;
use Smr\Page\AccountPage;
use Smr\Page\ReusableTrait;
use Smr\Template;

class AdminPermissionManage extends AccountPage {

	use ReusableTrait;
	public function __construct(
		private readonly ?int $adminAccountID = null,
	) {}

	#[Override]
	public function build(Account $account, Template $template): void {
		$admin_id = $this->adminAccountID;

		$template->pageTopic = 'Manage Admin Permissions';

		$adminLinks = [];
		$db = Database::getInstance();
		$dbResult = $db->read('SELECT account_id, login
					FROM account_has_permission JOIN account USING(account_id)
					GROUP BY account_id');
		foreach ($dbResult->records() as $dbRecord) {
			$accountID = $dbRecord->getInt('account_id');
			$page = new self($accountID);
			$adminLinks[$accountID] = [
				'href' => $page->href(),
				'name' => $dbRecord->getString('login'),
			];
		}

		if ($admin_id === null) {
			// If we don't have an account_id here display an account list
			$validatedAccounts = [];
			$dbResult = $db->select(
				'account',
				['validated' => $db->escapeBoolean(true)],
				['account_id', 'login'],
				orderBy: ['login'],
			);
			foreach ($dbResult->records() as $dbRecord) {
				$accountID = $dbRecord->getInt('account_id');
				if (!array_key_exists($accountID, $adminLinks)) {
					$validatedAccounts[$accountID] = $dbRecord->getString('login');
				}
			}

			$template->pageRenderer = fn() => AdminPermissionManageRenderer::renderSelect(
				AdminLinks: $adminLinks,
				ValidatedAccounts: $validatedAccounts,
				SelectAdminHREF: new AdminPermissionManageSelectProcessor()->href(),
			);
		} else {
			// get the account that we're editing
			$template->pageRenderer = fn() => AdminPermissionManageRenderer::renderEdit(
				AdminLinks: $adminLinks,
				EditAccount: Account::getAccount($admin_id),
				ProcessingHREF: new AdminPermissionManageProcessor($admin_id)->href(),
				CancelHREF: new self()->href(),
				PermissionCategories: AdminPermissions::getPermissionsByCategory(),
			);
		}

	}

}
