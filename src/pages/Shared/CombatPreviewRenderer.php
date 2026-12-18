<?php declare(strict_types=1);

namespace Smr\Pages\Shared;

use Smr\Combat\NormalCombatantInterface;
use Smr\HardwareType;
use Smr\Player;
use Smr\Port;
use Smr\Ship;

class CombatPreviewRenderer {

	private const array DEFENSE_HARDWARE = [
		HARDWARE_SHIELDS => [
			'colourClass' => 'shields',
			'icon' => 'shields.png',
		],
		HARDWARE_COMBAT => [
			'colourClass' => 'cds',
			'icon' => 'cd.png',
		],
		HARDWARE_ARMOUR => [
			'colourClass' => 'red',
			'icon' => 'armour.png',
		],
	];

	/**
	 * @param array<string, array<int, Player|NormalCombatantInterface>> $fleets
	 */
	public static function render(
		array $fleets,
		Player $viewer,
		bool $hasScanner,
		bool $separateScales = false,
	): void {
		$fleets = array_map(array_values(...), $fleets);
		$rowCount = max([0, ...array_map(count(...), $fleets)]);

		// Don't display table if there are no Attackers or Defenders
		if ($rowCount === 0) {
			return;
		}

		// Compare defense totals within each fleet, or across both fleets.
		$scales = [];
		foreach ($fleets as $label => $fleet) {
			$scales[$label] = 1;
			if ($hasScanner) {
				foreach ($fleet as $entry) {
					$combatant = $entry instanceof Player ? $entry->getShip() : $entry;
					$capacities = array_column(self::getDefenseHardware($combatant), 'capacity');
					$scales[$label] = max([$scales[$label], ...$capacities]);
				}
			}
		}
		$commonScale = max([1, ...$scales]);
		$columnCount = count($fleets);
		?>

		<table class="standard centered" style="width:<?php echo 47.5 * $columnCount; ?>%">
			<tr><?php
				foreach ($fleets as $label => $fleet) { ?>
					<th width="<?php echo 100 / $columnCount; ?>%"><?php echo $label; ?> (<?php echo count($fleet); ?>)</th><?php
				} ?>
			</tr><?php
			for ($row = 0; $row < $rowCount; ++$row) { ?>
				<tr><?php
					foreach ($fleets as $label => $fleet) { ?>
						<td><?php
							if (isset($fleet[$row])) {
								self::renderCombatant(
									entry: $fleet[$row],
									viewer: $viewer,
									hasScanner: $hasScanner,
									maxDefenseCapacity: $separateScales ? $scales[$label] : $commonScale,
								);
							} ?>
						</td><?php
					} ?>
				</tr><?php
			} ?>
		</table><?php
		if ($hasScanner) { ?>
			<p class="center examineDefenseLegend"><?php
				foreach (self::DEFENSE_HARDWARE as $hardwareTypeID => $hardware) {
					$label = htmlspecialchars(HardwareType::get($hardwareTypeID)->name); ?>
					<span class="<?php echo $hardware['colourClass']; ?>">&#9632; <img src="images/<?php echo $hardware['icon']; ?>" width="16" height="16" alt="<?php echo $label; ?>" title="<?php echo $label; ?>" /></span><?php
				} ?>
			</p><?php
		}
	}

	/**
	 * @return array<int, array{current: int, capacity: int}>
	 */
	private static function getDefenseHardware(NormalCombatantInterface $combatant): array {
		return [
			HARDWARE_SHIELDS => [
				'current' => $combatant->getShields(),
				'capacity' => $combatant->getMaxShields(),
			],
			HARDWARE_COMBAT => [
				'current' => $combatant->getCDs() * CD_ARMOUR,
				'capacity' => $combatant->getMaxCDs() * CD_ARMOUR,
			],
			HARDWARE_ARMOUR => [
				'current' => $combatant->getArmour(),
				'capacity' => $combatant->getMaxArmour(),
			],
		];
	}

	private static function renderCombatant(
		Player|NormalCombatantInterface $entry,
		Player $viewer,
		bool $hasScanner,
		int $maxDefenseCapacity,
	): void {
		$combatant = $entry instanceof Player ? $entry->getShip() : $entry;
		if ($combatant instanceof Ship && !$viewer->traderMAPAlliance($combatant->getPlayer())) {
			$attackRating = $combatant->getDisplayAttackRating();
			$displayDefenseRating = $combatant->getDisplayDefenseRating();
		} else {
			$attackRating = $combatant->getAttackRating();
			$displayDefenseRating = $combatant->getDefenseRating();
		}
		$attackRating = number_format($attackRating);
		$defenseRating = get_colored_text_range(
			value: $displayDefenseRating,
			maxValue: $combatant->getMaxDefenseRating(),
			text: number_format($displayDefenseRating),
		);
		?>
		<div class="examineTraderRow<?php if ($entry instanceof Player && $entry->hasNewbieStatus()) { ?> newbie<?php } ?>">
			<div><?php
				if ($entry instanceof Player) { ?>
					<?php echo $entry->getLevelName(); ?><br />
					<?php echo $entry->getDisplayName(); ?><br />
					Race: <?php echo $entry->getRaceName(); ?><br />
					Alliance: <?php echo $entry->getAllianceDisplayName(); ?><?php
				} else { ?>
					<span class="yellow bold"><?php echo $combatant->getCombatName(); ?></span><br />
					Level: <?php echo $combatant->getLevel(); ?><?php
					if ($combatant instanceof Port) { ?>
						<br />Race: <?php echo $combatant->getRaceName(); ?><?php
					}
				} ?>
			</div>
			<div><?php
				if ($combatant instanceof Ship) { ?>
					<span class="yellow bold"><?php echo $combatant->getName(); ?></span><br /><?php
				} ?>
				Rating: <?php echo $attackRating; ?>/<?php echo $defenseRating; ?><?php
				if ($hasScanner) { ?>
					<br /><?php echo $combatant instanceof Port ? 'Turrets' : 'Weapons'; ?>: <?php echo $combatant->getNumWeapons(); ?><?php
				} ?>
			</div><?php
			if ($hasScanner) {
				$defenses = self::getDefenseHardware($combatant); ?>
				<div class="examineDefenseBars"><?php
					foreach (self::DEFENSE_HARDWARE as $hardwareTypeID => $hardware) {
						if ($defenses[$hardwareTypeID]['capacity'] > 0) {
							self::renderDefenseBar(
								colourClass: $hardware['colourClass'],
								label: HardwareType::get($hardwareTypeID)->name,
								current: $defenses[$hardwareTypeID]['current'],
								capacity: $defenses[$hardwareTypeID]['capacity'],
								scale: $maxDefenseCapacity,
							);
						} else { ?>
							<span class="examineDefenseBarPlaceholder"></span><?php
						}
					} ?>
				</div><?php
			} ?>
		</div>
		<?php
	}

	private static function renderDefenseBar(
		string $colourClass,
		string $label,
		int $current,
		int $capacity,
		int $scale,
	): void {
		$height = 100 * $capacity / $scale;
		$fill = $capacity > 0 ? 100 * min($current, $capacity) / $capacity : 0;
		?>
		<span class="examineDefenseBar <?php echo $colourClass; ?>" style="height:<?php echo $height; ?>%" title="<?php echo htmlentities($label); ?>">
			<span style="height:<?php echo $fill; ?>%"></span>
		</span><?php
	}

}
