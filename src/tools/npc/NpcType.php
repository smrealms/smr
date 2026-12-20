<?php declare(strict_types=1);

namespace Smr\Npc;

use Smr\Npc\Exceptions\FinalAction;
use Smr\Player;

/**
 * Backing values match the ENUM values stored in npc_players.npc_type.
 */
enum NpcType: string {

	case Trader = 'Trader';
	case Raider = 'Raider';
	case Sleeper = 'Sleeper';

	public function createActor(Player $player): NpcActor {
		return match ($this) {
			self::Trader => new NpcActorTrader($player),
			self::Raider => new NpcActorRaider($player),
			self::Sleeper => throw new FinalAction(),
		};
	}

}
