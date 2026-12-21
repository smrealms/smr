<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Override;
use Smr\Account;
use Smr\AdminPermissions;
use Smr\Page\AccountPage;
use Smr\Template;

class AdminTools extends AccountPage {

	public function __construct(
		private readonly ?string $message = null,
		private readonly ?string $errorMessage = null,
	) {}

	#[Override]
	public function build(Account $account, Template $template): void {
		$template->pageTopic = 'Admin Tools';

		$adminPermissions = [];
		foreach (array_keys($account->getPermissions()) as $permissionID) {
			[$name, $link, $categoryID] = AdminPermissions::getPermissionInfo($permissionID);
			$adminPermissions[$categoryID][] = [
				'Link' => $link === null ? false : new $link()->href(),
				'Name' => $name,
			];
		}

		$template->pageRenderer = fn() => AdminToolsRenderer::render(
			ErrorMessage: $this->errorMessage,
			Message: $this->message,
			AdminPermissions: $adminPermissions,
		);
	}

}
