<?php declare(strict_types=1);

namespace Smr\Pages\Player\Bar;

use Override;
use Smr\Database;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class TalkToBartender extends PlayerPage {

	public function __construct(
		private readonly int $locationID,
		private ?string $message = null,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$template->pageTopic = 'Talk to Bartender';
		Menu::bar($this->locationID);

		// We save the displayed message in session since it is randomized
		if ($this->message === null) {
			$db = Database::getInstance();
			$dbResult = $db->read('SELECT message FROM bar_tender WHERE game_id = :game_id ORDER BY rand() LIMIT 1', [
				'game_id' => $db->escapeNumber($player->getGameID()),
			]);
			if ($dbResult->hasRecord()) {
				$message = 'I heard... ' . htmlentities(word_filter($dbResult->record()->getString('message'))) . '<br /><br />Got anything else to tell me?';
			} else {
				$message = 'I havent heard anything recently... got anything to tell me?';
			}
			$this->message = $message;
		}
		$template->pageRenderer = fn() => TalkToBartenderRenderer::render(
			ThisPlayer: $player,
			Message: bbify($this->message),
			ProcessGossipHREF: new TalkToBartenderGossipProcessor($this->locationID)->href(),
			ProcessTipHREF: new TalkToBartenderTipProcessor($this->locationID)->href(),
			BackHREF: new BarMain($this->locationID)->href(),
			ListenHREF: new self($this->locationID)->href(),
		);
	}

}
