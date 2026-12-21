<?php declare(strict_types=1);

namespace Smr\Pages\Account;

use Override;
use Smr\Account;
use Smr\Page\AccountPageProcessor;

class PreferencesTransferProcessor extends AccountPageProcessor {

	public function __construct(
		private readonly int $amount,
		private readonly int $accountID,
	) {}

	#[Override]
	public function build(Account $account): never {
		// take from us
		$account->decreaseSmrCredits($this->amount);
		// add to recepient
		$toAccount = Account::getAccount($this->accountID);
		$toAccount->increaseSmrCredits($this->amount);

		$message = '<span class="green">SUCCESS: </span>You have sent SMR credits.';

		$this::getLandingPage($message)->go();
	}

}
