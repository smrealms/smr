<?php declare(strict_types=1);

namespace Smr\Pages\Admin\UniGen;

use Override;
use Smr\Account;
use Smr\Galaxy;
use Smr\Page\AccountPage;
use Smr\Page\ReusableTrait;
use Smr\PlanetTypes\PlanetTypeID;
use Smr\Request;
use Smr\Template;

class CreatePlanets extends AccountPage {

	use ReusableTrait;
	public function __construct(
		private readonly int $gameID,
		private EditGalaxy $returnTo,
		private ?int $galaxyID = null,
	) {}

	#[Override]
	public function build(Account $account, Template $template): void {
		$this->galaxyID ??= Request::getInt('gal_on');
		$this->returnTo->galaxyID = $this->galaxyID;

		// Initialize all planet counts to zero
		$numberOfPlanets = [];
		foreach (PlanetTypeID::cases() as $typeID) {
			$numberOfPlanets[$typeID->value] = 0;
		}

		// Get the current number of each type of planet
		$galaxy = Galaxy::getGalaxy($this->gameID, $this->galaxyID);
		foreach ($galaxy->getSectors() as $galSector) {
			$planet = $galSector->getPlanetOrNull();
			if ($planet !== null) {
				$numberOfPlanets[$planet->getTypeID()->value]++;
			}
		}

		$template->pageRenderer = fn() => CreatePlanetsRenderer::render(
			Galaxies: Galaxy::getGameGalaxies($this->gameID),
			JumpGalaxyHREF: new self($this->gameID, $this->returnTo)->href(),
			Galaxy: $galaxy,
			NumberOfPlanets: $numberOfPlanets,
			CreatePlanetsFormHREF: new CreatePlanetsProcessor(
				$this->gameID,
				$this->galaxyID,
				$this->returnTo,
			)->href(),
			CancelHREF: $this->returnTo->href(),
		);
	}

}
