<?php declare(strict_types=1);

namespace Smr\Pages\Player\Bank;

use Override;
use Smr\Database;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Session;
use Smr\Template;

class AnonBankDetail extends PlayerPage {

	public function __construct(
		private readonly int $anonBankID,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$session = Session::getInstance();

		$account_num = $this->anonBankID;
		$maxValue = $session->getRequestVarInt('maxValue', 0);
		$minValue = $session->getRequestVarInt('minValue', 0);

		$db = Database::getInstance();
		$dbResult = $db->select('anon_bank', [
			'anon_id' => $account_num,
			'game_id' => $player->getGameID(),
		]);
		$dbRecord = $dbResult->record();

		$balance = $dbRecord->getInt('amount');

		if ($maxValue <= 0) {
			$dbResult = $db->read('SELECT IFNULL(MAX(transaction_id), 5) as max_transaction_id FROM anon_bank_transactions
						WHERE game_id = :game_id
						AND anon_id = :anon_id', [
				'anon_id' => $db->escapeNumber($account_num),
				'game_id' => $db->escapeNumber($player->getGameID()),
			]);
			$maxValue = $dbResult->record()->getInt('max_transaction_id');
		}

		if ($minValue <= 0 || $minValue >= $maxValue) {
			$minValue = max(1, $maxValue - 5);
		}

		$query = 'SELECT *
					FROM player
					JOIN anon_bank_transactions USING (game_id, player_id)
					WHERE player.game_id = :game_id
					AND anon_bank_transactions.anon_id = :anon_id';
		$sqlParams = [
			'game_id' => $db->escapeNumber($player->getGameID()),
			'anon_id' => $db->escapeNumber($account_num),
		];

		if ($maxValue > 0) {
			$query .= ' AND transaction_id >= :min_transaction_id
						AND transaction_id <= :max_transaction_id
						ORDER BY time LIMIT :limit';
			$dbResult = $db->read($query, [
				...$sqlParams,
				'min_transaction_id' => $db->escapeNumber($minValue),
				'max_transaction_id' => $db->escapeNumber($maxValue),
				'limit' => $db->escapeNumber(1 + $maxValue - $minValue),
			]);
		} else {
			$query .= ' ORDER BY time LIMIT 10';
			$dbResult = $db->read($query, $sqlParams);
		}

		// only if we have at least one result
		$transactions = [];
		if ($dbResult->hasRecord()) {
			$showHREF = new self($account_num)->href();

			foreach ($dbResult->records() as $dbRecord) {
				$transactionPlayer = Player::getPlayer($dbRecord->getInt('player_id'), dbRecord: $dbRecord);
				$transaction = $dbRecord->getString('transaction');
				$amount = number_format($dbRecord->getInt('amount'));
				$transactions[$dbRecord->getInt('transaction_id')] = [
					'date' => date($player->getAccount()->getDateTimeFormatSplit(), $dbRecord->getInt('time')),
					'payment' => $transaction === 'Payment' ? $amount : '',
					'deposit' => $transaction === 'Deposit' ? $amount : '',
					'link' => $transactionPlayer->getLinkedDisplayName(),
				];
			}
		} else {
			$showHREF = null;
		}

		$template->pageTopic = 'Anonymous Account #' . $account_num;
		Menu::bank();

		$template->pageRenderer = fn() => AnonBankDetailRenderer::render(
			Balance: $balance,
			MinValue: $minValue,
			MaxValue: $maxValue,
			ShowHREF: $showHREF,
			Transactions: $transactions,
			TransactionPage: new AnonBankDetailProcessor($account_num),
		);
	}

}
