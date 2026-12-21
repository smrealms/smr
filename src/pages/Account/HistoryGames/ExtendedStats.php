<?php declare(strict_types=1);

namespace Smr\Pages\Account\HistoryGames;

use Override;
use Smr\Account;
use Smr\Template;

class ExtendedStats extends HistoryPage {

	public function __construct(
		#[Override]
		protected readonly string $historyDatabase,
		#[Override]
		protected readonly int $historyGameID,
		#[Override]
		protected readonly string $historyGameName,
	) {}

	#[Override]
	protected function buildHistory(Account $account, Template $template): void {
		$template->pageTopic = 'Extended Stats : ' . $this->historyGameName;
		$this->addMenu($template);

		$categories = [
			'Most Dangerous Sectors',
			'Top Mined Sectors',
			'Top Planets',
			'Top Alliance Kills',
			'Top Alliance Deaths',
		];
		$links = [];
		foreach ($categories as $category) {
			$page = new ExtendedStatsDetail($this->historyDatabase, $this->historyGameID, $this->historyGameName, $category);
			$links[$category] = $page->href();
		}
		$template->pageRenderer = fn() => ExtendedStatsRenderer::render($links);
	}

}
