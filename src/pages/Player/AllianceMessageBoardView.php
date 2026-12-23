<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Alliance;
use Smr\Database;
use Smr\Epoch;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Template;

class AllianceMessageBoardView extends PlayerPage {

	use ReusableTrait;
	/**
	 * @param array<int> $threadIDs
	 * @param array<int, string> $threadTopics
	 * @param array<int, bool> $allianceEyesOnly
	 */
	public function __construct(
		private readonly int $allianceID,
		private readonly array $threadIDs,
		private readonly array $threadTopics,
		private readonly array $allianceEyesOnly,
		private int $threadIndex,
		public ?string $preview = null,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$allianceID = $this->allianceID;

		$alliance = Alliance::getAlliance($allianceID, $player->getGameID());
		$thread_index = $this->threadIndex;
		$thread_id = $this->threadIDs[$thread_index];

		$template->pageTopic = htmlentities($this->threadTopics[$thread_index]);
		Menu::alliance($alliance->getAllianceID());

		$db = Database::getInstance();
		$db->replace('player_read_thread', [
			...$player->SQLID,
			'game_id' => $player->getGameID(),
			'alliance_id' => $alliance->getAllianceID(),
			'thread_id' => $thread_id,
			'time' => Epoch::time() + 2,
		]);

		$mbWrite = true;
		if ($alliance->getAllianceID() !== $player->getAllianceID()) {
			$dbResult = $db->read('SELECT 1 FROM alliance_treaties
							WHERE (alliance_id_1 = :alliance_id OR alliance_id_1 = :player_alliance_id)
							AND (alliance_id_2 = :alliance_id OR alliance_id_2 = :player_alliance_id)
							AND game_id = :game_id
							AND mb_write = 1 AND official = \'TRUE\'', [
				'alliance_id' => $db->escapeNumber($alliance->getAllianceID()),
				'player_alliance_id' => $db->escapeNumber($player->getAllianceID()),
				'game_id' => $db->escapeNumber($player->getGameID()),
			]);
			$mbWrite = $dbResult->hasRecord();
		}

		if (isset($this->threadIDs[$thread_index - 1])) {
			$page = clone($this);
			$page->threadIndex -= 1;
			$prevThread = ['Topic' => $this->threadTopics[$thread_index - 1], 'Href' => $page->href()];
		} else {
			$prevThread = null;
		}
		if (isset($this->threadIDs[$thread_index + 1])) {
			$page = clone($this);
			$page->threadIndex += 1;
			$nextThread = ['Topic' => $this->threadTopics[$thread_index + 1], 'Href' => $page->href()];
		} else {
			$nextThread = null;
		}

		$thread = [];
		$thread['AllianceEyesOnly'] = $this->allianceEyesOnly[$thread_index];
		//for report type (system sent) messages
		$players = [
			PLAYER_ID_PLANET => 'Planet Reporter',
			PLAYER_ID_BANK_REPORTER => 'Bank Reporter',
		];
		$dbResult = $db->read('SELECT player.*
					FROM player
					JOIN alliance_thread USING (game_id)
					WHERE game_id = :game_id
						AND alliance_thread.alliance_id = :alliance_id AND alliance_thread.thread_id = :thread_id', [
			...$alliance->SQLID,
			'thread_id' => $db->escapeNumber($thread_id),
		]);
		foreach ($dbResult->records() as $dbRecord) {
			$playerID = $dbRecord->getInt('player_id');
			$players[$playerID] = Player::getPlayer($playerID, dbRecord: $dbRecord)->getLinkedDisplayName(false);
		}

		$dbResult = $db->read('SELECT mb_messages FROM player_has_alliance_role JOIN alliance_has_roles USING(game_id,alliance_id,role_id) WHERE player_id = :player_id AND alliance_id = :alliance_id LIMIT 1', [
			...$player->SQLID,
			'alliance_id' => $db->escapeNumber($alliance->getAllianceID()),
		]);
		$thread['CanDelete'] = $dbResult->record()->getBoolean('mb_messages');

		$dbResult = $db->select(
			'alliance_thread',
			[...$alliance->SQLID, 'thread_id' => $thread_id],
			['text', 'player_id', 'time', 'reply_id'],
			orderBy: ['reply_id'],
		);

		$thread['CanDelete'] = $dbResult->getNumRecords() > 1 && $thread['CanDelete'];
		$thread['Replies'] = [];
		foreach ($dbResult->records() as $dbRecord) {
			$replyID = $dbRecord->getInt('reply_id');
			$thread['Replies'][$replyID] = [
				'Sender' => $players[$dbRecord->getInt('player_id')],
				'Message' => $dbRecord->getString('text'),
				'SendTime' => $dbRecord->getInt('time'),
			];
			if ($thread['CanDelete']) {
				$page = new AllianceMessageBoardDeleteReplyProcessor($allianceID, $this, $thread_id, $replyID);
				$thread['Replies'][$replyID]['DeleteHref'] = $page->href();
			}
		}

		if ($mbWrite || $player->isObserver()) {
			$page = new AllianceMessageBoardAddProcessor($allianceID, $this, $thread_id);
			$thread['CreateThreadReplyFormPage'] = $page;
		}

		$template->pageRenderer = fn() => AllianceMessageBoardViewRenderer::render(
			PrevThread: $prevThread,
			NextThread: $nextThread,
			Thread: $thread,
			Preview: $this->preview,
			ThisAccount: $player->getAccount(),
		);
	}

}
