<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Alliance;
use Smr\Database;
use Smr\Game;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Template;

class AllianceList extends PlayerPage {

	use ReusableTrait;
	#[Override]
	public function build(Player $player, Template $template): void {
		$template->pageTopic = 'List Of Alliances';

		$allowCreate = !$player->hasAlliance() && (!$player->getGame()->isGameType(Game::GAME_TYPE_DRAFT) || $player->isDraftLeader());
		$createAllianceHREF = $allowCreate ? new AllianceCreate()->href() : null;

		// get list of alliances
		$db = Database::getInstance();
		$dbResult = $db->read('SELECT
		count(player_id) as alliance_member_count,
		sum(experience) as alliance_xp,
		floor(avg(experience)) as alliance_avg,
		alliance.*
		FROM player
		JOIN alliance USING (game_id, alliance_id)
		WHERE leader_player_id > 0
		AND game_id = :game_id
		GROUP BY alliance_id
		ORDER BY alliance_name ASC', [
			'game_id' => $db->escapeNumber($player->getGameID()),
		]);

		$alliances = [];
		foreach ($dbResult->records() as $dbRecord) {
			$allianceID = $dbRecord->getInt('alliance_id');
			$alliance = Alliance::getAlliance($allianceID, $player->getGameID(), false, $dbRecord);

			$alliances[$allianceID] = [
				'Name' => $alliance->getAllianceDisplayName(true),
				'TotalExperience' => $dbRecord->getInt('alliance_xp'),
				'AverageExperience' => $dbRecord->getInt('alliance_avg'),
				'Members' => $dbRecord->getInt('alliance_member_count'),
				'OpenRecruitment' => $alliance->getRecruitType() === Alliance::RECRUIT_OPEN,
			];
		}

		$template->pageRenderer = fn() => AllianceListRenderer::render(
			template: $template,
			CreateAllianceHREF: $createAllianceHREF,
			Alliances: $alliances,
		);
	}

}
