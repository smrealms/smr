<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Override;
use Smr\Account;
use Smr\Messages;
use Smr\Page\AccountPage;
use Smr\Template;

class ReportedMessageReply extends AccountPage {

	public function __construct(
		private readonly int $offenderPlayerID,
		private readonly int $offendedPlayerID,
		private readonly ?string $offenderPreview = null,
		private readonly ?int $offenderBanPoints = null,
		private readonly ?string $offendedPreview = null,
		private readonly ?int $offendedBanPoints = null,
	) {}

	#[Override]
	public function build(Account $account, Template $template): void {
		$template->pageTopic = 'Reply To Reported Messages';

		$page = new ReportedMessageReplyProcessor(
			offenderPlayerID: $this->offenderPlayerID,
			offendedPlayerID: $this->offendedPlayerID,
		);

		$offender = Messages::getMessagePlayer($this->offenderPlayerID);
		if (is_object($offender)) {
			$offender = $offender->getDisplayName() . ' (Login: ' . $offender->getAccount()->getLogin() . ')';
		}

		$offended = Messages::getMessagePlayer($this->offendedPlayerID);
		if (is_object($offended)) {
			$offended = $offended->getDisplayName() . ' (Login: ' . $offended->getAccount()->getLogin() . ')';
		}

		$template->pageRenderer = fn() => ReportedMessageReplyRenderer::render(
			NotifyReplyFormPage: $page,
			Offender: $offender,
			Offended: $offended,
			PreviewOffender: $this->offenderPreview,
			OffenderBanPoints: $this->offenderBanPoints,
			PreviewOffended: $this->offendedPreview,
			OffendedBanPoints: $this->offendedBanPoints,
		);
	}

}
