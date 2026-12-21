<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

class AllianceMessageBoardDeleteReplyProcessor extends PlayerPageProcessor {

	public function __construct(
		private readonly int $allianceID,
		private readonly AllianceMessageBoardView $lastPage,
		private readonly int $threadID,
		private readonly int $replyID,
	) {}

	#[Override]
	public function build(Player $player): never {
		$db = Database::getInstance();
		$db->delete('alliance_thread', [
			'game_id' => $player->getGameID(),
			'alliance_id' => $this->allianceID,
			'thread_id' => $this->threadID,
			'reply_id' => $this->replyID,
		]);
		$this->lastPage->go();
	}

}
