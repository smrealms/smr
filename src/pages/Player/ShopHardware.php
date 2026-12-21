<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Location;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class ShopHardware extends PlayerPage {

	public function __construct(
		private readonly int $locationID,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		if (!$player->getSector()->hasLocation($this->locationID)) {
			create_error('That location does not exist in this sector');
		}

		$location = Location::getLocation($player->getGameID(), $this->locationID);
		$template->pageTopic = $location->getName();

		$hardwareSold = [];
		foreach ($location->getHardwareSold() as $hardwareTypeID => $hardwareType) {
			$page = new ShopHardwareProcessor($hardwareTypeID, $this->locationID);
			$hardwareSold[$hardwareTypeID] = [
				'Page' => $page,
				'Cost' => $hardwareType->cost,
				'Name' => $hardwareType->name,
			];
		}

		$template->pageRenderer = fn() => ShopHardwareRenderer::render(
			HardwareSold: $hardwareSold,
			ThisShip: $player->getShip(),
		);
	}

}
