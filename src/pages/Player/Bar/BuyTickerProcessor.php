<?php declare(strict_types=1);

namespace Smr\Pages\Player\Bar;

use Override;
use Smr\Database;
use Smr\Epoch;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;
use Smr\Request;

class BuyTickerProcessor extends PlayerPageProcessor {

	public function __construct(
		private readonly int $locationID,
	) {}

	#[Override]
	public function build(Player $player): never {
		$account = $player->getAccount();

		if ($account->getTotalSmrCredits() < CREDITS_PER_TICKER) {
			create_error('You don\'t have enough SMR Credits. Donate to SMR to gain SMR Credits!');
		}
		$type = Request::get('type');
		$expires = Epoch::time();
		$ticker = $player->getTicker($type);
		if ($ticker !== false) {
			$expires = $ticker['Expires'];
		}
		$expires += 5 * 86400;

		$db = Database::getInstance();
		$db->replace('player_has_ticker', [
			'player_id' => $player->getPlayerID(),
			'game_id' => $player->getGameID(),
			'type' => $type,
			'expires' => $expires,
		]);

		//take credits
		$account->decreaseTotalSmrCredits(CREDITS_PER_TICKER);

		//offer another drink and such
		$message = '<div class="center">Your system has been added.  Enjoy!</div><br />';
		new BarMain($this->locationID, $message)->go();
	}

}
