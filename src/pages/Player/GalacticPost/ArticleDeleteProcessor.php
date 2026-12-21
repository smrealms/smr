<?php declare(strict_types=1);

namespace Smr\Pages\Player\GalacticPost;

use Override;
use Smr\Database;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;

class ArticleDeleteProcessor extends PlayerPageProcessor {

	public function __construct(
		private readonly int $articleID,
	) {}

	#[Override]
	public function build(Player $player): never {
		$db = Database::getInstance();
		$db->delete('galactic_post_article', [
			'game_id' => $player->getGameID(),
			'article_id' => $this->articleID,
		]);

		new ArticleView()->go();
	}

}
