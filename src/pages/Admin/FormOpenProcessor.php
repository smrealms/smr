<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Override;
use Smr\Account;
use Smr\Database;
use Smr\Page\AccountPageProcessor;

class FormOpenProcessor extends AccountPageProcessor {

	public function __construct(
		private readonly bool $isOpen,
		private readonly string $type,
	) {}

	#[Override]
	public function build(Account $account): never {
		$db = Database::getInstance();
		$db->update(
			'open_forms',
			['open' => $db->escapeBoolean(!$this->isOpen)],
			['type' => $this->type],
		);

		new FormOpen()->go();
	}

}
