<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Smr\HardwareType;
use Smr\Pages\Shared\ShipHardwareRenderer;
use Smr\Pages\Shared\ShipWeaponsRenderer;
use Smr\Player;

class ExamineFriendlyTraderRenderer {

	public static function render(Player $TargetPlayer, bool $DisplayShipImages): void {
		$Ship = $TargetPlayer->getShip();
		$CustomShipName = $TargetPlayer->getCustomShipName($DisplayShipImages);
		?>
		<table class="standard centered inset">
			<tr>
				<th colspan="3">
					<span class="yellow"><?php echo $Ship->getName(); ?></span><?php
					if ($CustomShipName !== false) { ?>
						<br /><?php echo $CustomShipName; ?><?php
					} ?>
				</th>
			</tr>
			<tr>
				<th width="33%">Pilot</th>
				<th width="34%">Hardware</th>
				<th width="33%">Weapons</th>
			</tr>
			<tr>
				<td class="top">
					<?php echo $TargetPlayer->getLevelName(); ?><br />
					<?php echo $TargetPlayer->getLinkedDisplayName(false); ?><br />
					Race: <?php echo $TargetPlayer->getRaceName(); ?><br />
					Alliance: <?php echo $TargetPlayer->getAllianceDisplayName(true, true); ?>
				</td>
				<td class="top"><?php
					ShipHardwareRenderer::render($TargetPlayer); ?><br /><?php
					foreach ([HARDWARE_MINE, HARDWARE_COMBAT, HARDWARE_SCOUT, HARDWARE_CARGO] as $HardwareTypeID) { ?>
						<?php echo HardwareType::get($HardwareTypeID)->name; ?> : <?php echo $Ship->getHardware($HardwareTypeID); ?>/<?php echo $Ship->getType()->getMaxHardware($HardwareTypeID); ?><br /><?php
					}
					if ($Ship->hasActiveIllusion()) { ?>
						<br />Illusion : <span class="npcColour"><?php echo $Ship->getIllusion()->getName(); ?> (<?php echo $Ship->getIllusion()->attackRating; ?>/<?php echo $Ship->getIllusion()->defenseRating; ?>)</span><?php
					} ?>
				</td>
				<td class="top"><?php
					ShipWeaponsRenderer::renderList($Ship); ?><br /><?php
					ShipWeaponsRenderer::renderSummary($Ship); ?>
				</td>
			</tr>
		</table>
		<?php
	}

}
