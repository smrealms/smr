<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Epoch;
use Smr\Force;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Template;

class ForcesList extends PlayerPage {

	use ReusableTrait;
	#[Override]
	public function build(Player $player, Template $template): void {
		$template->pageTopic = 'View Forces';

		$db = Database::getInstance();
		$dbResult = $db->read('SELECT *
					FROM sector_has_forces
					WHERE owner_player_id = :owner_player_id
					AND expire_time >= :now
					ORDER BY sector_id ASC', [
			'owner_player_id' => $db->escapeNumber($player->getPlayerID()),
			'now' => $db->escapeNumber(Epoch::time()),
		]);

		$forces = [];
		foreach ($dbResult->records() as $dbRecord) {
			$forces[] = Force::getForce($player->getGameID(), $dbRecord->getInt('sector_id'), $dbRecord->getInt('owner_player_id'), false, $dbRecord);
		}

		$template->pageRenderer = fn() => ForcesListRenderer::render(
			template: $template,
			Forces: $forces,
			ThisAccount: $player->getAccount(),
		);
	}

}
