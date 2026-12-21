<?php declare(strict_types=1);

namespace Smr\Pages\Account;

use Override;
use Smr\Account;
use Smr\Page\AccountPage;
use Smr\Page\ReusableTrait;
use Smr\Template;

class BugReport extends AccountPage {

	use ReusableTrait;
	#[Override]
	public function build(Account $account, Template $template): void {
		$template->pageTopic = 'Report a Bug';

		$template->pageRenderer = fn() => BugReportRenderer::render(
			ThisAccount: $account,
		);
	}

}
