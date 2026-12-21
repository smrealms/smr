<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\AllianceInvite;
use Smr\Database;
use Smr\Epoch;
use Smr\Menu;
use Smr\Page\PlayerPage;
use Smr\Player;
use Smr\Template;

class AllianceInvitePlayer extends PlayerPage {

	#[Override]
	public function build(Player $player, Template $template): void {
		$alliance = $player->getAlliance();
		$game = $player->getGame();

		$template->pageTopic = $alliance->getAllianceDisplayName(false, true);
		Menu::alliance($alliance->getAllianceID());

		// Get list of pending invitations
		$pendingInvites = [];
		foreach (AllianceInvite::getAll($player->getAllianceID(), $player->getGameID()) as $invite) {
			$page = new AllianceInviteCancelProcessor($invite);

			$invited = $invite->getReceiver();
			$pendingInvites[$invited->getPlayerID()] = [
				'invited' => $invited->getDisplayName(true),
				'invited_by' => $invite->getSender()->getDisplayName(),
				'expires' => format_time($invite->getExpires() - Epoch::time(), true),
				'cancelHREF' => $page->href(),
			];
		}

		// Get list of players eligible to join this alliance.
		// List those who joined the game most recently first.
		$invitePlayers = [];
		if ($alliance->hasRoomForPlayer()) {
			$db = Database::getInstance();
			$dbResult = $db->read('SELECT * FROM player
			            WHERE game_id = :game_id
			              AND alliance_id != :alliance_id
			              AND npc = :npc
			            ORDER BY player_id DESC', [
				'game_id' => $db->escapeNumber($player->getGameID()),
				'alliance_id' => $db->escapeNumber($alliance->getAllianceID()),
				'npc' => $db->escapeBoolean(false),
			]);
			foreach ($dbResult->records() as $dbRecord) {
				$invitePlayer = Player::getPlayer(
					playerID: $dbRecord->getInt('player_id'),
					dbRecord: $dbRecord,
				);
				if (array_key_exists($invitePlayer->getPlayerID(), $pendingInvites)) {
					// Don't display players we've already invited
					continue;
				}
				if ($alliance->hasRoomForPlayer($invitePlayer)) {
					$invitePlayers[] = $invitePlayer;
				}
			}
		}

		$template->pageRenderer = fn() => AllianceInvitePlayerRenderer::render(
			PendingInvites: $pendingInvites,
			InvitePlayers: $invitePlayers,
			ThisGame: $game,
			ThisAlliance: $alliance,
			InviteHREF: new AllianceInvitePlayerProcessor()->href(),
		);
	}

}
