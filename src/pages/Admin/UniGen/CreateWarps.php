<?php declare(strict_types=1);

namespace Smr\Pages\Admin\UniGen;

use Override;
use Smr\Account;
use Smr\Database;
use Smr\Galaxy;
use Smr\Page\AccountPage;
use Smr\Page\ReusableTrait;
use Smr\Sector;
use Smr\Template;

class CreateWarps extends AccountPage {

	use ReusableTrait;

	public function __construct(
		private readonly int $gameID,
		private readonly int $galaxyID,
		private readonly EditGalaxy $returnTo,
		private readonly ?string $message = null,
	) {}

	#[Override]
	public function build(Account $account, Template $template): void {
		$db = Database::getInstance();

		$galaxies = Galaxy::getGameGalaxies($this->gameID);
		$galaxy = Galaxy::getGalaxy($this->gameID, $this->galaxyID);

		$template->pageTopic = 'Warps for Galaxy : ' . $galaxy->getDisplayName() . ' (' . $galaxy->getGalaxyID() . ')';

		// Initialize warps array
		$warps = [];
		foreach ($galaxies as $gal1) {
			$warps[$gal1->getGalaxyID()] = [];
			foreach ($galaxies as $gal2) {
				$warps[$gal1->getGalaxyID()][$gal2->getGalaxyID()] = 0;
			}
		}

		//get totals
		$dbResult = $db->read('SELECT sector_id, warp FROM sector WHERE warp != 0 AND game_id = :game_id', [
			'game_id' => $db->escapeNumber($this->gameID),
		]);
		foreach ($dbResult->records() as $dbRecord) {
			$warp1 = Sector::getSector($this->gameID, $dbRecord->getInt('sector_id'));
			$warp2 = Sector::getSector($this->gameID, $dbRecord->getInt('warp'));
			if (
				$warp1->getGalaxyID() === $warp2->getGalaxyID()
				&& $warp1->getSectorID() > $warp2->getSectorID()
			) {
				// For warps within the same galaxy, even though there will be two
				// sectors with warps, we still consider this as "one warp" (pair).
				// Since we're looping over all sectors, we'll hit this twice for each
				// same-galaxy warp pair, so skip one of them.
				continue;
			}
			$warps[$warp1->getGalaxyID()][$warp2->getGalaxyID()]++;
		}

		// Get links to other pages
		$galLinks = [];
		foreach ($galaxies as $gal) {
			$page = new self($this->gameID, $gal->getGalaxyID(), $this->returnTo);
			$galLinks[$gal->getGalaxyID()] = $page->href();
		}

		$template->pageRenderer = fn() => CreateWarpsRenderer::render(
			Message: $this->message,
			GalLinks: $galLinks,
			SubmitHREF: new CreateWarpsProcessor($this->gameID, $this->galaxyID, $this->returnTo)->href(),
			CancelHREF: $this->returnTo->href(),
			Galaxy: $galaxy,
			Galaxies: $galaxies,
			Warps: $warps,
		);
	}

}
