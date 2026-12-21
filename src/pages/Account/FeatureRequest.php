<?php declare(strict_types=1);

namespace Smr\Pages\Account;

use Override;
use Smr\Account;
use Smr\Database;
use Smr\Epoch;
use Smr\Globals;
use Smr\Page\AccountPage;
use Smr\Page\ReusableTrait;
use Smr\Template;

class FeatureRequest extends AccountPage {

	use ReusableTrait;
	// Feature Requests show up as new for this many days
	private const int NEW_REQUEST_DAYS = 30;
	private const string CATEGORY_NEW = 'New';

	public function __construct(
		private readonly string $category = self::CATEGORY_NEW,
	) {}

	#[Override]
	public function build(Account $account, Template $template): void {
		$db = Database::getInstance();

		if (!Globals::isFeatureRequestOpen()) {
			create_error('Feature requests are currently not being accepted.');
		}

		$thisStatus = self::statusFromCategory($this->category);

		$template->pageTopic = 'Feature Requests - ' . $this->category;

		$requestCategories = [
			self::CATEGORY_NEW => 'Open requests active within the past ' . self::NEW_REQUEST_DAYS . ' days',
			'All Open' => 'All requests that remain open for voting',
			'Accepted' => 'Features planned for future implementation',
			'Implemented' => 'Features that have already been implemented',
			'Rejected' => 'Features that are not planned for implementation',
		];

		$categoryTable = [];
		foreach ($requestCategories as $category => $description) {
			$status = self::statusFromCategory($category);

			$page = new self($category);
			$categoryTable[$category] = [
				'Selected' => $category === $this->category,
				'HREF' => $page->href(),
				'Count' => self::getFeaturesCount($status, ($category === self::CATEGORY_NEW) ? self::NEW_REQUEST_DAYS : false),
				'Description' => $description,
			];
		}

		// Can the players vote for features on the current page?
		$canVote = $thisStatus === 'Opened';

		if ($canVote) {
			$featureVotes = [];
			$dbResult = $db->select('account_votes_for_feature', [
				'account_id' => $account->getAccountID(),
			]);
			foreach ($dbResult->records() as $dbRecord) {
				$featureVotes[$dbRecord->getInt('feature_request_id')] = $dbRecord->getString('vote_type');
			}
		}
		$dbResult = $db->read('SELECT *
					FROM feature_request
					JOIN feature_request_comments super USING(feature_request_id)
					WHERE comment_id = (
						SELECT MIN(comment_id)
						FROM feature_request_comments
						WHERE feature_request_id = super.feature_request_id
					)
					AND status = :status
					AND (
						:category_is_not_new OR
						EXISTS(SELECT posting_time FROM feature_request_comments WHERE feature_request_id = super.feature_request_id AND posting_time > :new_post_time)
					)
					ORDER BY (SELECT MAX(posting_time) FROM feature_request_comments WHERE feature_request_id = super.feature_request_id) DESC', [
			'status' => $db->escapeString($thisStatus),
			'category_is_not_new' => $this->category !== self::CATEGORY_NEW,
			'new_post_time' => Epoch::time() - self::NEW_REQUEST_DAYS * 86400,
		]);
		$featureModerator = $account->hasPermission(PERMISSION_MODERATE_FEATURE_REQUEST);
		$featureRequestVoteFormPage = new FeatureRequestVoteProcessor($this);
		$featureRequests = [];
		if ($dbResult->hasRecord()) {
			foreach ($dbResult->records() as $dbRecord) {
				$featureRequestID = $dbRecord->getInt('feature_request_id');
				$featureRequests[$featureRequestID] = [
					'RequestID' => $featureRequestID,
					'Message' => $dbRecord->getString('text'),
					'Votes' => [
						'FAVOURITE' => 0,
						'YES' => 0,
						'NO' => 0,
					],
					'VotedFor' => $featureVotes[$featureRequestID] ?? false,
				];
				if ($featureModerator) {
					$featureRequests[$featureRequestID]['RequestAccount'] = Account::getAccount($dbRecord->getInt('poster_id'));
				}

				$dbResult2 = $db->read('SELECT COUNT(*), vote_type
							FROM account_votes_for_feature
							WHERE feature_request_id = :feature_request_id
							GROUP BY vote_type', [
					'feature_request_id' => $db->escapeNumber($featureRequestID),
				]);
				foreach ($dbResult2->records() as $dbRecord2) {
					$featureRequests[$featureRequestID]['Votes'][$dbRecord2->getString('vote_type')] = $dbRecord2->getInt('COUNT(*)');
				}
				$numComments = $db->count('feature_request_comments', [
					'feature_request_id' => $featureRequestID,
				]);
				$featureRequests[$featureRequestID]['Comments'] = $numComments;
				$commentsPage = new FeatureRequestComments($featureRequestID, $this);
				$featureRequests[$featureRequestID]['CommentsHREF'] = $commentsPage->href();
			}
		}

		$template->pageRenderer = fn() => FeatureRequestRenderer::render(
			CategoryTable: $categoryTable,
			CanVote: $canVote,
			FeatureModerator: $featureModerator,
			FeatureRequestVoteFormPage: $featureRequestVoteFormPage,
			FeatureRequests: $featureRequests,
			FeatureRequestFormHREF: new FeatureRequestProcessor()->href(),
		);
	}

	private static function statusFromCategory(string $category): string {
		return ($category === self::CATEGORY_NEW || $category === 'All Open') ? 'Opened' : $category;
	}

	private static function getFeaturesCount(string $status, int|false $daysNew = false): int {
		$db = Database::getInstance();
		$query = '
			SELECT COUNT(*) AS count
			FROM feature_request
			JOIN feature_request_comments super USING(feature_request_id)
			WHERE comment_id = (
				SELECT MIN(comment_id)
				FROM feature_request_comments
				WHERE feature_request_id = super.feature_request_id
			)
			AND status = :status';
		$sqlParams = [
			'status' => $db->escapeString($status),
		];
		if ($daysNew === false) {
			$dbResult = $db->read($query, $sqlParams);
		} else {
			$query .= ' AND EXISTS(SELECT posting_time FROM feature_request_comments WHERE feature_request_id = super.feature_request_id AND posting_time > :n_days_ago)';
			$dbResult = $db->read($query, [
				...$sqlParams,
				'n_days_ago' => Epoch::time() - $daysNew * 86400,
			]);
		}
		return $dbResult->record()->getInt('count');
	}

}
