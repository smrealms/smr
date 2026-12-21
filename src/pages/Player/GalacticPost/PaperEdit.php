<?php declare(strict_types=1);

namespace Smr\Pages\Player\GalacticPost;

use Override;
use Smr\Database;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class PaperEdit extends PlayerPage {

	public function __construct(
		private readonly int $paperID,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		$template->pageTopic = 'Edit Paper';
		Menu::galacticPost();

		$db = Database::getInstance();
		$sqlParams = [
			'paper_id' => $this->paperID,
			'game_id' => $player->getGameID(),
		];
		$dbResult = $db->select('galactic_post_paper', $sqlParams, ['title']);
		$title = bbify($dbResult->record()->getString('title'));

		$dbResult = $db->read('SELECT * FROM galactic_post_paper_content JOIN galactic_post_article USING (game_id, article_id) WHERE paper_id = :paper_id AND game_id = :game_id', $sqlParams);

		$articles = [];
		foreach ($dbResult->records() as $dbRecord) {
			$page = new PaperEditProcessor($this->paperID, $dbRecord->getInt('article_id'));
			$articles[] = [
				'title' => bbify($dbRecord->getString('title')),
				'text' => bbify($dbRecord->getString('text')),
				'editHREF' => $page->href(),
			];
		}

		$template->pageRenderer = fn() => PaperEditRenderer::render(
			PaperTitle: $title,
			Articles: $articles,
		);
	}

}
