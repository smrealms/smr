<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Smr\Npc\NpcActorTrader;
use Smr\Npc\NpcType;

class AllianceManageNpcsChangeOrdersRenderer {

	/**
	 * @param array<int, \Smr\ShipType> $Ships
	 */
	public static function render(
		string $NpcName,
		NpcType $Type,
		string $ShipName,
		array $Ships,
		string $RoleHREF,
		string $ShipHREF,
		string $BackHREF,
	): void {
		?>
		<p>
			Change Orders for <?php echo $NpcName; ?><br />
			<small>NOTE: You will not be able to make changes while an NPC is busy!</small>
		</p>
		<br />

		<h2>Ship</h2>
		<form method="POST" action="<?php echo $ShipHREF; ?>">
			<table class="standardnobord">
				<tr>
					<td class="top"><b>Current ship:</b></td>
					<td><?php echo htmlentities($ShipName); ?></td>
				</tr>
				<tr>
					<td class="top"><b>New ship:</b></td><?php
					if ($Ships !== []) { ?>
						<td>
							<select name="ship_type_id" id="ship_type_id"><?php
								foreach ($Ships as $id => $ship) { ?>
									<option value="<?php echo $id; ?>"><?php echo htmlentities($ship->getName()) . ' (' . number_format($ship->getCost()) . ' credits)'; ?></option><?php
								} ?>
							</select>
							<button type="submit">Purchase</button>
						</td><?php
					} else { ?>
						<td>No ship upgrades are available.</td><?php
					} ?>
				</tr>
			</table>
		</form>
		<br /><br />

		<h2>Role</h2>
		<table class="standardnobord"><?php
			foreach (NpcType::cases() as $type) {
				$description = match ($type) {
					NpcType::Trader => 'Trade in racial and neutral galaxies. Use trade profits for ship upgrades, unless given a specific ship supplied by the alliance. Deposit ' . NpcActorTrader::DEPOSIT_PROFITS_PERCENT . '% of profits into the alliance bank.',
					NpcType::Raider => 'Participate in scheduled operations against ports and NPC planets. Follow the alliance Flagship until a target is chosen. UNO as necessary using alliance funds. Will <i>not</i> participate in non-NPC ship vs. ship combat.',
					NpcType::Sleeper => 'Remain idle and accumulate turns until given new orders.',
				}; ?>
				<tr>
					<td class="top"><b><?php echo $type->value; ?>:</b></td>
					<td><?php echo $description; ?></td>
				</tr><?php
			} ?>
		</table>

		<form method="POST" action="<?php echo $RoleHREF; ?>">
			<select name="npc_type" id="npc_type"><?php
				foreach (NpcType::cases() as $type) { ?>
					<option value="<?php echo $type->value; ?>"<?php if ($Type === $type) { ?> selected<?php } ?>><?php echo $type->value; ?></option><?php
				} ?>
			</select>
			<button type="submit">Set role</button>
		</form>
		<br /><br />
		<a href="<?php echo $BackHREF; ?>">&lt;&lt; Back</a>
		<?php
	}

}
