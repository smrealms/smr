<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Override;
use Smr\Database;
use Smr\Menu;
use Smr\Messages;
use Smr\Page\PlayerPage;
use Smr\Page\ReusableTrait;
use Smr\Player;
use Smr\Template;

class MessageBox extends PlayerPage {

	use ReusableTrait;
	#[Override]
	public function build(Player $player, Template $template): void {
		$db = Database::getInstance();

		Menu::messages();

		$template->pageTopic = 'View Messages';

		$messageBoxes = [];
		foreach (Messages::getMessageTypeNames() as $message_type_id => $message_type_name) {
			$messageBox = [];
			$messageBox['Name'] = $message_type_name;

			// do we have unread msges in that folder?
			if ($message_type_id === MSG_SENT) {
				$messageBox['HasUnread'] = false;
			} else {
				$dbResult = $db->select(
					'message',
					[
						...$player->SQLID,
						'message_type_id' => $message_type_id,
						'msg_read' => $db->escapeBoolean(false),
						'receiver_delete' => $db->escapeBoolean(false),
					],
					limit: 1,
				);
				$messageBox['HasUnread'] = $dbResult->hasRecord();
			}

			// get number of msges
			if ($message_type_id === MSG_SENT) {
				$count = $db->count('message', [
					'sender_player_id' => $player->getPlayerID(),
					'message_type_id' => MSG_PLAYER,
					'sender_delete' => $db->escapeBoolean(false),
				]);
			} else {
				$count = $db->count('message', [
					...$player->SQLID,
					'message_type_id' => $message_type_id,
					'receiver_delete' => $db->escapeBoolean(false),
				]);
			}
			$messageBox['MessageCount'] = $count;

			$page = new MessageView($message_type_id);
			$messageBox['ViewHref'] = $page->href();

			$page = new MessageBoxDeleteProcessor($message_type_id);
			$messageBox['DeleteHref'] = $page->href();
			$messageBoxes[] = $messageBox;
		}

		$template->pageRenderer = fn() => MessageBoxRenderer::render(
			template: $template,
			MessageBoxes: $messageBoxes,
		);
	}

}
