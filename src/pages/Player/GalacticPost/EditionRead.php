<?php declare(strict_types=1);

namespace Smr\Pages\Player\GalacticPost;

use Override;
use Smr\Database;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class EditionRead extends PlayerPage {

	public function __construct(
		private readonly int $gameID,
		private readonly ?int $paperID,
		private readonly bool $showBackButton = false,
	) {}

	#[Override]
	public function build(Player $player, Template $template): void {
		Menu::galacticPost();

		$backHREF = null;
		if ($this->paperID !== null) {

			// Create link back to past editions
			if ($this->showBackButton) {
				$backHREF = new PastEditionSelect($this->gameID)->href();
			}

			$db = Database::getInstance();
			$dbResult = $db->select(
				'galactic_post_paper',
				['game_id' => $this->gameID, 'paper_id' => $this->paperID],
				['title'],
			);
			$paper_name = bbify($dbResult->record()->getString('title'), $this->gameID);
			$template->pageTopic = 'Reading <i>Galactic Post</i> Edition : ' . $paper_name;

			//now get the articles in this paper.
			$dbResult = $db->read('SELECT * FROM galactic_post_paper_content JOIN galactic_post_article USING(game_id, article_id) WHERE paper_id = :paper_id AND game_id = :game_id', [
				'paper_id' => $db->escapeNumber($this->paperID),
				'game_id' => $db->escapeNumber($this->gameID),
			]);

			$articles = [];
			foreach ($dbResult->records() as $dbRecord) {
				$articles[] = [
					'title' => $dbRecord->getString('title'),
					'text' => $dbRecord->getString('text'),
				];
			}

			// Determine the layout of the articles on the page
			$articleLayout = [];
			$row = 0;
			foreach ($articles as $i => $article) {
				$articleLayout[$row][] = $article;

				// start a new row every 2 articles
				if ($i % 2 === 1) {
					$row++;
				}
			}
		} else {
			$template->pageTopic = 'Galactic Post';
			$articleLayout = null;
		}

		$template->pageRenderer = fn() => EditionReadRenderer::render(
			PaperGameID: $this->gameID,
			BackHREF: $backHREF,
			ArticleLayout: $articleLayout,
		);
	}

}
