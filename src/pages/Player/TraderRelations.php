<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Globals;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Race;
use Smr\Template;

class TraderRelations extends PlayerPage {

	use ReusableTrait;
	#[Override]
	public function build(Player $player, Template $template): void {
		$template->pageTopic = 'Trader Relations';

		Menu::trader();

		$politicalRelations = [];
		$personalRelations = [];

		$raceRelations = Globals::getRaceRelations($player->getGameID(), $player->getRaceID());
		foreach (Race::getAllNames() as $raceID => $raceName) {
			$politicalRelations[$raceName] = $raceRelations[$raceID];
			$personalRelations[$raceName] = $player->getPersonalRelation($raceID);
		}

		$template->pageRenderer = fn() => TraderRelationsRenderer::render(
			PoliticalRelations: $politicalRelations,
			PersonalRelations: $personalRelations,
		);
	}

}
