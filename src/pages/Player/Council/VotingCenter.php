<?php declare(strict_types=1);

namespace Smr\Pages\Player\Council;

use Override;
use Smr\CouncilVoting;
use Smr\Database;
use Smr\Epoch;
use Smr\Globals;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Race;
use Smr\Template;

class VotingCenter extends PlayerPage {

	use ReusableTrait;
	#[Override]
	public function build(Player $player, Template $template): void {
		if (!$player->isOnCouncil()) {
			create_error('You have to be on the council in order to vote.');
		}

		$template->pageTopic = 'Ruling Council Of ' . $player->getRaceName();
		Menu::council($player->getRaceID());

		// determine for what we voted
		$db = Database::getInstance();
		$dbResult = $db->select('player_votes_relation', $player->SQLID);
		$votedForRace = null;
		$votedFor = null;
		if ($dbResult->hasRecord()) {
			$dbRecord = $dbResult->record();
			$votedForRace = $dbRecord->getInt('race_id_2');
			$votedFor = $dbRecord->getString('action');
		}

		$voteRelations = [];
		$raceRelations = Globals::getRaceRelations($player->getGameID(), $player->getRaceID());
		foreach (Race::getPlayableIDs() as $raceID) {
			if ($raceID === $player->getRaceID()) {
				continue;
			}
			$page = new VotingCenterProcessor($raceID);
			$voteRelations[$raceID] = [
				'VotePage' => $page,
				'Increased' => $votedForRace === $raceID && $votedFor === 'INC',
				'Decreased' => $votedForRace === $raceID && $votedFor === 'DEC',
				'Relations' => $raceRelations[$raceID],
			];
		}

		$voteTreaties = [];
		$dbResult = $db->read('SELECT * FROM race_has_voting
					WHERE :now < end_time
					AND game_id = :game_id
					AND race_id_1 = :race_id_1', [
			'now' => $db->escapeNumber(Epoch::time()),
			'game_id' => $db->escapeNumber($player->getGameID()),
			'race_id_1' => $db->escapeNumber($player->getRaceID()),
		]);

		foreach ($dbResult->records() as $dbRecord) {
			$otherRaceID = $dbRecord->getInt('race_id_2');
			$voteType = $dbRecord->getString('type');

			$votePage = new VotingCenterProcessor($otherRaceID);

			$votes = CouncilVoting::countVotes(
				race_id_1: $player->getRaceID(),
				race_id_2: $otherRaceID,
				gameID: $player->getGameID(),
			);

			$dbResult2 = $db->select(
				'player_votes_pact',
				[
					...$player->SQLID,
					'race_id_1' => $player->getRaceID(),
					'race_id_2' => $otherRaceID,
				],
				['vote'],
			);
			$votedFor = '';
			if ($dbResult2->hasRecord()) {
				$votedFor = $dbResult2->record()->getString('vote'); // this should be a boolean
			}

			$vetoPage = null;
			if ($player->isPresident()) {
				$vetoPage = new VotingCenterVetoProcessor(
					otherRaceID: $otherRaceID,
					voteType: $voteType,
				);
			}

			$voteTreaties[$otherRaceID] = [
				'VotePage' => $votePage,
				'VetoPage' => $vetoPage,
				'Type' => $voteType,
				'EndTime' => $dbRecord->getInt('end_time'),
				'For' => $votedFor === 'YES',
				'Against' => $votedFor === 'NO',
				'NoVotes' => $votes['NO'],
				'YesVotes' => $votes['YES'],
			];
		}

		$template->pageRenderer = fn() => VotingCenterRenderer::render(
			VoteRelations: $voteRelations,
			VoteTreaties: $voteTreaties,
			ThisAccount: $player->getAccount(),
			ThisPlayer: $player,
		);
	}

}
