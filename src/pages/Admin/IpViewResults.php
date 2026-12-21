<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Exception;
use Override;
use Smr\Account;
use Smr\Alliance;
use Smr\Database;
use Smr\Page\AccountPage;
use Smr\Page\ReusableTrait;
use Smr\Session;
use Smr\Template;

class IpViewResults extends AccountPage {

	use ReusableTrait;
	#[Override]
	public function build(Account $account, Template $template): void {
		$session = Session::getInstance();
		$variable = $session->getRequestVar('variable');
		$type = $session->getRequestVar('type');

		$db = Database::getInstance();

		if ($type === 'comp_share') {
			new ComputerSharing()->go();
		}

		if ($type === 'list') {
			//=========================================================
			// List all IPs
			//=========================================================

			//we are listing ALL IPs
			$dbResult = $db->read('SELECT ip, account_id, host FROM account_has_ip GROUP BY ip, account_id, host ORDER BY ip');
			$ip_array = [];
			//make sure we have enough but not too mant to reduce lag
			foreach ($dbResult->records() as $dbRecord) {
				$id = $dbRecord->getInt('account_id');
				$ip = $dbRecord->getString('ip');
				$host = $dbRecord->getString('host');
				$ip_array[] = ['ip' => $ip, 'id' => $id, 'host' => $host];
			}

			$rows = [];
			foreach ($ip_array as $db_ent) {
				$db_ip = $db_ent['ip'];
				$host = $db_ent['host'];
				$account_id = $db_ent['id'];
				$acc = Account::getAccount($account_id);
				$disabled = $acc->isDisabled();
				$close_reason = $disabled !== false ? $disabled['Reason'] : '';

				$row = [
					'account_id' => $account_id,
					'login' => $acc->getLogin(),
					'ip' => $db_ip,
					'host' => $host,
					'close_reason' => $close_reason,
					'checked' => '', // set below only if matches
					'suspicion' => '', // set below only if matches
				];

				$match_id = 0;
				foreach ($ip_array as $db_ent2) {
					if ($db_ip === $db_ent2['ip'] && $account_id !== $db_ent2['id']) {
						$match_id = $db_ent2['id'];
						break;
					}
				}
				$matches = $match_id > 0;
				$row['matches'] = $matches;

				if ($matches) {
					$dbResult2 = $db->select('account_exceptions', ['account_id' => $account_id]);
					if ($dbResult2->hasRecord()) {
						$ex = $dbResult2->record()->getString('reason');
					} else {
						$ex = '';
					}

					if ($ex === '' && $close_reason === '') {
						$checked = 'checked';
					} else {
						$checked = '';
					}

					if ($ex !== '') {
						$suspicion = 'DB Exception - ' . $ex;
					} else {
						$suspicion = 'Match:' . $match_id;
					}

					$row['checked'] = $checked;
					$row['suspicion'] = $suspicion;
				}
				$rows[] = $row;
			}

			$template->pageRenderer = fn() => IpViewResultsRenderer::renderList(
				BackHREF: new IpView()->href(),
				CloseHREF: new AccountCloseProcessor()->href(),
				Rows: $rows,
			);

		} elseif ($type === 'account_ips') {
			//=========================================================
			// List all IPs for a specific account (id)
			//=========================================================
			$accountID = filter_var($variable, FILTER_VALIDATE_INT);
			if ($accountID === false) {
				create_error('Account id must be numeric.');
			}
			$summary = 'Account ' . $accountID . ' has had the following IPs at the following times.';
			$dbResult = $db->select('account_exceptions', ['account_id' => $accountID]);
			$accountException = $dbResult->hasRecord() ? $dbResult->record()->getString('reason') : null;
			$viewAccount = Account::getAccount($accountID);
			$disabled = $viewAccount->isDisabled();
			$closeReason = $disabled !== false ? $disabled['Reason'] : null;
			$rows = [];
			$dbResult = $db->select('account_has_ip', ['account_id' => $accountID], orderBy: ['time']);
			foreach ($dbResult->records() as $dbRecord) {
				$rows[] = [
					'ip' => $dbRecord->getString('ip'),
					'date' => date($account->getDateTimeFormat(), $dbRecord->getInt('time')),
					'host' => $dbRecord->getString('host'),
				];
			}

			$template->pageRenderer = fn() => IpViewResultsRenderer::renderAccountIps(
				BackHREF: new IpView()->href(),
				CloseHREF: new AccountCloseProcessor()->href(),
				Rows: $rows,
				BanAccountID: $accountID,
				Summary: $summary,
				Exception: $accountException,
				CloseReason: $closeReason,
			);

		} else {
			if ($type === 'search') {
				//=========================================================
				// Search for a specific IP
				//=========================================================
				$ip = $variable;
				$host = gethostbyaddr($ip);
				if ($host === $ip) {
					$host = 'unknown';
				}
				$summary = 'The following accounts have the IP address ' . $ip . ' (' . $host . ')';
				$dbResult = $db->select('account_has_ip', ['ip' => $ip], orderBy: ['account_id']);

			} elseif ($type === 'alliance_ips') {
				//=========================================================
				// List all IPs for a specific alliance
				//=========================================================
				[$allianceID, $gameID] = array_map(trim(...), explode('/', $variable));
				if (!is_numeric($gameID) || !is_numeric($allianceID)) {
					create_error('Incorrect format used.');
				}
				$allianceID = (int)$allianceID;
				$gameID = (int)$gameID;
				$name = Alliance::getAlliance($allianceID, $gameID)->getAllianceDisplayName();
				$dbResult = $db->read('SELECT ip.* FROM account_has_ip ip JOIN player USING(account_id) WHERE game_id = :game_id AND alliance_id = :alliance_id ORDER BY ip', [
					'game_id' => $db->escapeNumber($gameID),
					'alliance_id' => $db->escapeNumber($allianceID),
				]);
				$summary = 'Listing all IPs for alliance ' . $name . ' in game with ID ' . $gameID;

			} elseif ($type === 'wild_log') {
				//=========================================================
				// List all IPs for a wildcard login name
				//=========================================================
				$dbResult = $db->read('SELECT ip.* FROM account_has_ip ip JOIN account USING(account_id) WHERE login LIKE :login_like ORDER BY login, ip', [
					'login_like' => $db->escapeString($variable),
				]);
				$summary = 'Listing all IPs for login names LIKE ' . $variable;

			} elseif ($type === 'wild_in') {
				//=========================================================
				// List all IPs for a wildcard ingame name
				//=========================================================
				$dbResult = $db->read('SELECT ip.* FROM account_has_ip ip JOIN player USING(account_id) WHERE player_name LIKE :player_name_like ORDER BY player_name, ip', [
					'player_name_like' => $db->escapeString($variable),
				]);
				$summary = 'Listing all IPs for ingame names LIKE ' . $variable;

			} elseif ($type === 'compare') {
				//=========================================================
				// List all IPs for specified players
				//=========================================================
				$list = array_map(trim(...), explode(',', $variable));
				$dbResult = $db->read('SELECT ip.* FROM account_has_ip ip JOIN player USING(account_id) WHERE player_name IN (:player_names) ORDER BY ip', [
					'player_names' => $db->escapeArray($list),
				]);
				$summary = 'Listing all IPs for ingame names ' . $variable;

			} elseif ($type === 'compare_log') {
				//=========================================================
				// List all IPs for specified logins
				//=========================================================
				$list = array_map(trim(...), explode(',', $variable));
				$dbResult = $db->read('SELECT ip.* FROM account_has_ip ip JOIN account USING(account_id) WHERE login IN (:logins) ORDER BY ip', [
					'logins' => $db->escapeArray($list),
				]);
				$summary = 'Listing all IPs for logins ' . $variable;

			} elseif ($type === 'wild_ip') {
				//=========================================================
				// Wildcard IP search
				//=========================================================
				$dbResult = $db->read('SELECT ip, account_id, host, MAX(time) as time FROM account_has_ip WHERE ip LIKE :ip_like GROUP BY account_id, ip, host ORDER BY time DESC, ip', [
					'ip_like' => $db->escapeString($variable),
				]);
				$summary = 'Listing all IPs LIKE ' . $variable;

			} elseif ($type === 'wild_host') {
				//=========================================================
				// Wildcard host search
				//=========================================================
				$dbResult = $db->read('SELECT ip, account_id, host, MAX(time) as time FROM account_has_ip WHERE host LIKE :host_like GROUP BY account_id, ip, host ORDER BY time, ip', [
					'host_like' => $db->escapeString($variable),
				]);
				$summary = 'Listing all hosts LIKE ' . $variable;
			} else {
				throw new Exception('Unknown type: ' . $type);
			}

			// initialize history variables
			$last_id = null;
			$last_ip = null;

			$rows = [];
			foreach ($dbResult->records() as $dbRecord) {
				$id = $dbRecord->getInt('account_id');
				$time = $dbRecord->getInt('time');
				$ip = $dbRecord->getString('ip');
				$host = $dbRecord->getString('host');

				if ($id === $last_id && $ip === $last_ip) {
					continue;
				}
				$acc = Account::getAccount($id);
				$disabled = $acc->isDisabled();
				$close_reason = $disabled !== false ? $disabled['Reason'] : '';
				$dbResult2 = $db->select('player', ['account_id' => $id]);
				$names = [];
				foreach ($dbResult2->records() as $dbRecord2) {
					$names[] = $dbRecord2->getString('player_name');
				}
				$dbResult2 = $db->select('account_exceptions', ['account_id' => $id]);
				if ($dbResult2->hasRecord()) {
					$ex = $dbResult2->record()->getString('reason');
				} else {
					$ex = '';
				}
				$last_ip = $ip;
				$last_id = $id;

				$rows[] = [
					'account_id' => $id,
					'login' => $acc->getLogin(),
					'date' => date($account->getDateTimeFormat(), $time),
					'ip' => $ip,
					'host' => $host,
					'names' => htmlentities(implode(', ', array_unique($names))),
					'exception' => $ex,
					'close_reason' => $close_reason,
				];
			}
			$template->pageRenderer = fn() => IpViewResultsRenderer::renderSearchResults(
				BackHREF: new IpView()->href(),
				CloseHREF: new AccountCloseProcessor()->href(),
				Rows: $rows,
				Summary: $summary,
			);

		}

		$template->pageTopic = 'IP Search Results';
	}

}
