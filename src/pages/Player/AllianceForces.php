<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Alliance;
use Smr\Database;
use Smr\Epoch;
use Smr\Force;
use Smr\HardwareType;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Template;

class AllianceForces extends PlayerPage {

	use ReusableTrait;
	public function __construct(
		private readonly int $allianceID,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$allianceID = $this->allianceID;

		$alliance = Alliance::getAlliance($allianceID, $player->getGameID());
		$template->pageTopic = $alliance->getAllianceDisplayName(false, true);
		Menu::alliance($alliance->getAllianceID());

		$db = Database::getInstance();
		$dbResult = $db->read('
		SELECT sector_has_forces.*
		FROM player
		JOIN sector_has_forces ON player.player_id = sector_has_forces.owner_player_id
		WHERE player.game_id = :game_id
		AND player.alliance_id = :alliance_id
		AND expire_time >= :now
		ORDER BY sector_id ASC', [
			'game_id' => $db->escapeNumber($alliance->getGameID()),
			'alliance_id' => $db->escapeNumber($alliance->getAllianceID()),
			'now' => $db->escapeNumber(Epoch::time()),
		]);

		$total = ['Mines' => 0, 'CDs' => 0, 'SDs' => 0];
		$forces = [];
		foreach ($dbResult->records() as $dbRecord) {
			$force = Force::getForce(
				gameID: $player->getGameID(),
				sectorID: $dbRecord->getInt('sector_id'),
				ownerPlayerID: $dbRecord->getInt('owner_player_id'),
				dbRecord: $dbRecord,
			);
			$forces[] = $force;
			$total['Mines'] += $force->getMines();
			$total['CDs'] += $force->getCDs();
			$total['SDs'] += $force->getSDs();
		}

		$totalCost = [
			'Mines' => $total['Mines'] * HardwareType::get(HARDWARE_MINE)->cost,
			'CDs' => $total['CDs'] * HardwareType::get(HARDWARE_COMBAT)->cost,
			'SDs' => $total['SDs'] * HardwareType::get(HARDWARE_SCOUT)->cost,
		];

		$template->pageRenderer = fn() => AllianceForcesRenderer::render(
			template: $template,
			Total: $total,
			TotalCost: $totalCost,
			Forces: $forces,
			ThisAccount: $player->getAccount(),
		);
	}

}
