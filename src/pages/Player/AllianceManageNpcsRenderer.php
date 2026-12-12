<?php declare(strict_types=1);

namespace Smr\Pages\Player;

class AllianceManageNpcsRenderer {

	/**
	 * @param list<array{name: string, race: string, turns: int, lastActive: string, type: \Smr\Npc\NpcType, shipName: string, actions: ?array{dismissHref: string, ordersHref: string}}> $Npcs
	 */
	public static function render(array $Npcs): void {
		if (count($Npcs) > 0) { ?>
			<table class="standard center">
				<tr>
					<th>NPC</th>
					<th>Race</th>
					<th>Turns</th>
					<th>Last Active</th>
					<th>Role</th>
					<th>Ship</th>
					<th>Actions</th>
				</tr><?php
				foreach ($Npcs as $npc) { ?>
					<tr>
						<td><?php echo $npc['name']; ?></td>
						<td><?php echo $npc['race']; ?></td>
						<td><?php echo number_format($npc['turns']); ?></td>
						<td><?php echo $npc['lastActive']; ?></td>
						<td><?php echo $npc['type']->value; ?></td>
						<td><?php echo htmlentities($npc['shipName']); ?></td>
						<td><?php
							$actions = $npc['actions'];
							if ($actions === null) {
								echo 'Busy';
							} else { ?>
								<div class="buttonA">
									<a class="buttonA" href="<?php echo $actions['ordersHref']; ?>">Change Orders</a>
									<a class="buttonA" href="<?php echo $actions['dismissHref']; ?>">Dismiss</a>
								</div><?php
							} ?>
						</td>
					</tr><?php
				} ?>
			</table><?php
		} else { ?>
			<div>Your alliance does not have any hired NPCs at this time.</div><?php
		}

	}

}
