<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Page\PlayerPageProcessor;
use Smr\Page\ReusableTrait;
use Smr\Player;

class AllianceMessageBoardDeleteThreadProcessor extends PlayerPageProcessor {

	use ReusableTrait;

	public function __construct(
		private readonly int $allianceID,
		private readonly AllianceMessageBoard $lastPage,
		private readonly int $threadID,
	) {}

	#[Override]
	public function build(Player $player): never {
		$db = Database::getInstance();
		$sqlParams = [
			'game_id' => $player->getGameID(),
			'alliance_id' => $this->allianceID,
			'thread_id' => $this->threadID,
		];
		$db->delete('alliance_thread', $sqlParams);
		$db->delete('alliance_thread_topic', $sqlParams);
		$this->lastPage->go();
	}

}
