<?php declare(strict_types=1);

namespace Smr\Pages\Account;

use Override;
use Smr\Account;
use Smr\Database;
use Smr\Epoch;
use Smr\Page\AccountPage;
use Smr\Template;

class Vote extends AccountPage {

	#[Override]
	public function build(Account $account, Template $template): void {
		$template->pageTopic = 'Voting';

		$db = Database::getInstance();
		$dbResult = $db->select('voting', orderBy: ['end'], order: ['DESC']);
		$voting = [];
		if ($dbResult->hasRecord()) {
			$votedFor = [];
			$dbResult2 = $db->select('voting_results', [
				'account_id' => $account->getAccountID(),
			]);
			foreach ($dbResult2->records() as $dbRecord2) {
				$votedFor[$dbRecord2->getInt('vote_id')] = $dbRecord2->getInt('option_id');
			}

			foreach ($dbResult->records() as $dbRecord) {
				$voteID = $dbRecord->getInt('vote_id');
				$voting[$voteID]['ID'] = $voteID;
				$page = new VoteProcessor($voteID, new self());
				$voting[$voteID]['HREF'] = $page->href();
				$voting[$voteID]['Question'] = $dbRecord->getString('question');
				$active = $dbRecord->getInt('end') > Epoch::time();
				$voting[$voteID]['Active'] = $active;
				if ($active) {
					$voting[$voteID]['EndInfo'] = format_time($dbRecord->getInt('end') - Epoch::time(), true) . ' Remaining';
				} else {
					$voting[$voteID]['EndInfo'] = 'Ended ' . date($account->getDateFormat(), $dbRecord->getInt('end'));
				}

				$voting[$voteID]['Options'] = [];
				$dbResult2 = $db->read('SELECT option_id,text,count(account_id) FROM voting_options LEFT OUTER JOIN voting_results USING(vote_id,option_id) WHERE vote_id = :vote_id GROUP BY option_id', [
					'vote_id' => $db->escapeNumber($dbRecord->getInt('vote_id')),
				]);
				foreach ($dbResult2->records() as $dbRecord2) {
					$voting[$voteID]['Options'][$dbRecord2->getInt('option_id')]['ID'] = $dbRecord2->getInt('option_id');
					$voting[$voteID]['Options'][$dbRecord2->getInt('option_id')]['Text'] = $dbRecord2->getString('text');
					$voting[$voteID]['Options'][$dbRecord2->getInt('option_id')]['Chosen'] = isset($votedFor[$dbRecord->getInt('vote_id')]) && $votedFor[$voteID] === $dbRecord2->getInt('option_id');
					$voting[$voteID]['Options'][$dbRecord2->getInt('option_id')]['Votes'] = $dbRecord2->getInt('count(account_id)');
				}
			}
		}

		$template->pageRenderer = fn() => VoteRenderer::render(
			Voting: $voting,
		);
	}

}
