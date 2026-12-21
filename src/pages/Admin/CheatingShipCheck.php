<?php declare(strict_types=1);

namespace Smr\Pages\Admin;

use Override;
use Smr\Account;
use Smr\Database;
use Smr\Page\AccountPage;
use Smr\Template;

class CheatingShipCheck extends AccountPage {

	#[Override]
	public function build(Account $account, Template $template): void {
		$template->pageTopic = 'Ship Integrity Check';

		$db = Database::getInstance();
		$dbResult = $db->read('SELECT * FROM ship_type_support_hardware, player, ship_has_hardware, hardware_type '
			. 'WHERE ship_type_support_hardware.ship_type_id = player.ship_type_id AND '
			. 'player.player_id = ship_has_hardware.player_id AND '
			. 'ship_type_support_hardware.hardware_type_id = ship_has_hardware.hardware_type_id AND '
			. 'ship_has_hardware.hardware_type_id = hardware_type.hardware_type_id AND '
			. 'amount > max_amount');

		$excessHardware = [];
		foreach ($dbResult->records() as $dbRecord) {
			$page = new CheatingShipCheckProcessor(
				playerID: $dbRecord->getInt('player_id'),
				hardwareTypeID: $dbRecord->getInt('hardware_type_id'),
				maxAmount: $dbRecord->getInt('max_amount'),
			);

			$excessHardware[] = [
				'player' => htmlentities($dbRecord->getString('player_name')),
				'game_id' => $dbRecord->getInt('game_id'),
				'hardware' => $dbRecord->getString('hardware_name'),
				'amount' => $dbRecord->getInt('amount'),
				'max_amount' => $dbRecord->getInt('max_amount'),
				'fixHREF' => $page->href(),
			];
		}
		$template->pageRenderer = fn() => CheatingShipCheckRenderer::render($excessHardware);
	}

}
