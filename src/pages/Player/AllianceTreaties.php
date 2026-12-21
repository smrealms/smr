<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Alliance;
use Smr\Database;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;
use Smr\Treaty;

class AllianceTreaties extends PlayerPage {

	public function __construct(
		private readonly ?string $message = null,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$alliance = $player->getAlliance();

		$template->pageTopic = 'Alliance Treaties';
		Menu::alliance($alliance->getAllianceID());

		$alliances = [];
		$db = Database::getInstance();
		$dbResult = $db->read('SELECT * FROM alliance WHERE game_id = :game_id AND alliance_id != :alliance_id ORDER BY alliance_name', $alliance->SQLID);
		foreach ($dbResult->records() as $dbRecord) {
			$allianceID = $dbRecord->getInt('alliance_id');
			$alliance = Alliance::getAlliance($allianceID, $player->getGameID(), false, $dbRecord);
			$alliances[$allianceID] = $alliance->getAllianceDisplayName();
		}

		$offers = [];
		$dbResult = $db->select('alliance_treaties', [
			'official' => $db->escapeBoolean(false),
			'alliance_id_2' => $player->getAllianceID(),
			'game_id' => $player->getGameID(),
		]);
		foreach ($dbResult->records() as $dbRecord) {
			$offerTerms = [];
			foreach (array_keys(Treaty::TYPES) as $term) {
				if ($dbRecord->getBoolean($term)) {
					$offerTerms[] = $term;
				}
			}
			$otherAllianceID = $dbRecord->getInt('alliance_id_1');
			$page = new AllianceTreatiesProcessor($otherAllianceID, true, $dbRecord->getBoolean('aa_access'));
			$acceptHREF = $page->href();
			$page = new AllianceTreatiesProcessor($otherAllianceID, false);
			$rejectHREF = $page->href();

			$offers[] = [
				'Alliance' => Alliance::getAlliance($otherAllianceID, $player->getGameID()),
				'Terms' => $offerTerms,
				'AcceptHREF' => $acceptHREF,
				'RejectHREF' => $rejectHREF,
			];
		}

		$page = new AllianceTreatiesConfirm();

		$template->pageRenderer = fn() => AllianceTreatiesRenderer::render(
			Alliances: $alliances,
			Message: $this->message,
			Offers: $offers,
			SendOfferHREF: $page->href(),
		);
	}

}
