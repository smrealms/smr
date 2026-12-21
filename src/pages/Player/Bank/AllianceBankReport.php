<?php declare(strict_types=1);

namespace Smr\Pages\Player\Bank;

use Override;
use Smr\Alliance;
use Smr\Database;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class AllianceBankReport extends PlayerPage {

	private const int WITHDRAW = 0;
	private const int DEPOSIT = 1;

	public function __construct(
		private readonly int $allianceID,
		private readonly bool $reportSent = false,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$alliance_id = $this->allianceID;

		//get all transactions
		$db = Database::getInstance();
		$alliance = Alliance::getAlliance($alliance_id, $player->getGameID());
		$dbResult = $db->select('alliance_bank_transactions', $alliance->SQLID);
		if (!$dbResult->hasRecord()) {
			create_error('Your alliance has no recorded transactions.');
		}
		$trans = [];
		foreach ($dbResult->records() as $dbRecord) {
			$transType = ($dbRecord->getString('transaction') === 'Payment') ? self::WITHDRAW : self::DEPOSIT;
			$payeeId = ($dbRecord->getInt('exempt')) ? 0 : $dbRecord->getInt('player_id');
			// initialize payee if necessary
			if (!isset($trans[$payeeId])) {
				$trans[$payeeId] = [self::WITHDRAW => 0, self::DEPOSIT => 0];
			}
			$trans[$payeeId][$transType] += $dbRecord->getInt('amount');
		}

		//ordering
		$playerIDs = array_keys($trans);
		$totals = [];
		foreach ($trans as $accId => $transArray) {
			$totals[$accId] = $transArray[self::DEPOSIT] - $transArray[self::WITHDRAW];
		}
		arsort($totals, SORT_NUMERIC);
		$dbResult = $db->read('SELECT * FROM player WHERE player_id IN (:player_ids)', [
			'player_ids' => $db->escapeArray($playerIDs),
		]);
		$players = [0 => 'Alliance Funds'];
		foreach ($dbResult->records() as $dbRecord) {
			$recordPlayerID = $dbRecord->getInt('player_id');
			$recordPlayer = Player::getPlayer($recordPlayerID, dbRecord: $dbRecord);
			$players[$recordPlayerID] = $recordPlayer->getDisplayName(colorByAlignment: false);
		}

		//format it this way so its easy to send to the alliance MB if requested.
		$text = '<table class="nobord centered" cellspacing="1">';
		$text .= '<tr><th>Player</th><th>Deposits</th><th>Withdrawals</th><th>Total</th></tr>';
		$balance = 0;
		foreach ($totals as $accId => $total) {
			$balance += $total;
			$text .= '<tr>';
			$text .= '<td><span class="yellow">' . $players[$accId] . '</span></td>';
			$text .= '<td class="right">' . number_format($trans[$accId][self::DEPOSIT]) . '</td>';
			$text .= '<td class="right">-' . number_format($trans[$accId][self::WITHDRAW]) . '</td>';
			$text .= '<td class="right"><span class="';
			if ($total < 0) {
				$text .= 'red bold';
			} else {
				$text .= 'bold';
			}
			$text .= '">' . number_format($total) . '</span></td>';
			$text .= '</tr>';
		}
		$text .= '</table>';
		$text = '<div class="center"><br />Ending Balance: ' . number_format($balance) . '</div><br />' . $text;

		if (!$this->reportSent) {
			$sendReportHREF = new AllianceBankReportProcessor($alliance_id, $text)->href();
		} else {
			$sendReportHREF = null;
		}

		$template->pageTopic = 'Alliance Bank Report';
		Menu::bank();

		$template->pageRenderer = fn() => AllianceBankReportRenderer::render(
			BankReport: $text,
			SendReportHREF: $sendReportHREF,
		);
	}

}
