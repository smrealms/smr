<?php declare(strict_types=1);

namespace Smr\Pages\Player\Council;

use Override;
use Smr\Council;
use Smr\Database;
use Smr\Epoch;
use Smr\Html\Submit;
use Smr\Page\PlayerPageProcessor;
use Smr\Player;
use Smr\Race;
use Smr\Request;

class EmbassyProcessor extends PlayerPageProcessor {

	private const string ACTION = 'action';

	public readonly Submit $actionPeace;
	public readonly Submit $actionWar;

	public function __construct(
		private readonly int $otherRaceID,
	) {
		// Values are database enums and must not change
		$this->actionPeace = new Submit(self::ACTION, 'PEACE');
		$this->actionWar = new Submit(self::ACTION, 'WAR');
	}

	#[Override]
	public function build(Player $player): never {
		if (!$player->isPresident()) {
			create_error('Only the president can view the embassy.');
		}

		$race_id = $this->otherRaceID;
		$type = Request::get(self::ACTION);
		$time = Epoch::time() + TIME_FOR_COUNCIL_VOTE;

		$db = Database::getInstance();
		$numVotes = $db->count('race_has_voting', [
			'game_id' => $player->getGameID(),
			'race_id_1' => $player->getRaceID(),
		]);
		if ($numVotes > 2) {
			create_error('You can\'t initiate more than 3 votes at a time!');
		}

		if ($type === $this->actionPeace->value) {
			$dbResult = $db->select('race_has_voting', [
				'race_id_1' => $race_id,
				'race_id_2' => $player->getRaceID(),
				'game_id' => $player->getGameID(),
			]);
			if ($dbResult->hasRecord()) {
				create_error('You cannot start a peace vote with the ' . Race::getName($race_id) . ' at this time.');
			}
		}

		// Create the vote for the player's race
		$db->replace('race_has_voting', [
			'game_id' => $player->getGameID(),
			'race_id_1' => $player->getRaceID(),
			'race_id_2' => $race_id,
			'type' => $type,
			'end_time' => $time,
		]);

		// If voting for peace, the other race also has to vote
		if ($type === $this->actionPeace->value) {
			$db->replace('race_has_voting', [
				'game_id' => $player->getGameID(),
				'race_id_1' => $race_id,
				'race_id_2' => $player->getRaceID(),
				'type' => $type,
				'end_time' => $time,
			]);
		}

		// Send vote announcement to members of the player's council (war votes)
		// or both races' councils (peace votes).
		$councilMembers = Council::getRaceCouncil($player->getGameID(), $player->getRaceID());
		if ($type === $this->actionPeace->value) {
			$otherCouncil = Council::getRaceCouncil($player->getGameID(), $race_id);
			$councilMembers = array_merge($councilMembers, $otherCouncil);
		}

		// Construct the message to be sent to the council members.
		$color = ($type === $this->actionPeace->value ? 'dgreen' : 'red');
		$type_fancy = "<span class=\"$color\">$type</span>";
		$message = $player->getLevelName() . ' ' . $player->getBBLink()
			. " has initiated a vote for $type_fancy with the [race=$race_id]!"
			. ' You have ' . format_time(TIME_FOR_COUNCIL_VOTE)
			. ' to cast your vote.';

		foreach ($councilMembers as $councilPlayerID) {
			// don't send to the player who started the vote
			if ($player->getPlayerID() !== $councilPlayerID) {
				Player::sendMessageFromRace(
					raceID: $player->getRaceID(),
					receiverPlayerID: $councilPlayerID,
					message: $message,
					expires: $time,
				);
			}
		}

		new Embassy()->go();
	}

}
