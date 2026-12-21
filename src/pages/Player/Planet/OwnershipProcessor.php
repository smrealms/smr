<?php declare(strict_types=1);

namespace Smr\Pages\Player\Planet;

use Override;
use Smr\Database;
use Smr\Html\Submit;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;
use Smr\Request;

class OwnershipProcessor extends PlayerPageProcessor {

	private const string ACTION = 'action';

	public readonly Submit $actionTakeOwnership;
	public readonly Submit $actionSetPassword;
	public readonly Submit $actionRename;

	public function __construct() {
		$this->actionTakeOwnership = new Submit(self::ACTION, 'Take Ownership');
		$this->actionSetPassword = new Submit(self::ACTION, 'Set Password');
		$this->actionRename = new Submit(self::ACTION, 'Rename');
	}

	#[Override]
	public function build(Player $player): never {
		if (!$player->isLandedOnPlanet()) {
			create_error('You are not on a planet!');
		}
		// get a planet from the sector where the player is in
		$planet = $player->getSectorPlanet();
		$action = Request::get(self::ACTION);

		if ($action === $this->actionTakeOwnership->value) {
			if ($planet->hasOwner() && $planet->getPassword() !== Request::get('password')) {
				create_error('You entered an incorrect password for this planet!');
			}

			// delete all previous ownerships
			$db = Database::getInstance();
			$db->update(
				'planet',
				[
					'owner_player_id' => 0,
					'password' => '',
				],
				[
					'owner_player_id' => $player->getPlayerID(),
				],
			);

			// set ownership
			$planet->setOwnerPlayerID($player->getPlayerID());
			$planet->removePassword();
			$player->log(LOG_TYPE_PLANETS, 'Player takes ownership of planet.');
		} elseif ($action === $this->actionRename->value) {
			$name = Request::get('name');
			if ($name === '') {
				create_error('You cannot leave your planet nameless!');
			}
			// rename planet
			$planet->setName($name);
			$player->log(LOG_TYPE_PLANETS, 'Player renames planet to ' . $name . '.');

		} elseif ($action === $this->actionSetPassword->value) {
			// set password
			$password = Request::get('password');
			$planet->setPassword($password);
			$player->log(LOG_TYPE_PLANETS, 'Player sets planet password to ' . $password);
		}

		new Ownership()->go();
	}

}
