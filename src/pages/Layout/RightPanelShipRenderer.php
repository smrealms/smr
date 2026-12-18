<?php declare(strict_types=1);

namespace Smr\Pages\Layout;

use Smr\Globals;
use Smr\Pages\Shared\ShipHardwareRenderer;
use Smr\Pages\Shared\ShipWeaponsRenderer;
use Smr\TradeGood;

class RightPanelShipRenderer {

	public static function render(RightPanelData $data): void {
		$ThisPlayer = $data->player;
		$ThisShip = $ThisPlayer->getShip();
		$HardwareLink = $data->hardwareLink;
		$ForceDropLink = $data->forcesDropLink;
		$CargoJettisonLink = $data->cargoJettisonLink;
		$WeaponReorderLink = $data->weaponReorderLink;
		$DropMineLink = $data->dropMineLink;
		$DropCDLink = $data->dropCDLink;
		$DropSDLink = $data->dropSDLink;
		?>
		<span id="flagship"><?php
			if ($ThisPlayer->isFlagship()) {
				?><img title="Alliance Flagship" alt="Alliance Flagship" src="images/flagship.png" width="16" height="12" />&nbsp;<span style="color:#06F">Flagship</span><br /><?php
			}
		?></span>
		<a href="ship_list.php" target="shipList">
			<span id="ship_name">
				<span class="yellow bold"><?php echo $ThisShip->getName(); ?></span>
			</span>
		</a><br />
		<?php
		if ($ThisPlayer->hasCustomShipName()) {
			echo $ThisPlayer->getCustomShipName(); ?><br /><?php
		}
		ShipHardwareRenderer::render(player: $ThisPlayer, hardwareLink: $HardwareLink, ajax: true); ?><br /><?php
		if ($ThisShip->hasCloak()) { ?>
			<span id="cloak"><a href="<?php echo $HardwareLink; ?>"><?php
				if ($ThisShip->isCloaked()) {
					?><strong class="green">*** Cloak active ***</strong><?php
				} else {
					?><strong class="red">*** Cloak inactive ***</strong><?php
				} ?>
			</a></span>
			<br /><br /><?php
		}
		if ($ThisShip->hasActiveIllusion()) { ?>
			<a href="<?php echo $HardwareLink; ?>">
				<span class="npcColour"><?php echo $ThisShip->getIllusion()->getName(); ?></span><br />
				IG Rating : <?php echo $ThisShip->getIllusion()->attackRating; ?>/<?php echo $ThisShip->getIllusion()->defenseRating; ?>
			</a><br />
			<br /><?php
		} ?>
		<a href="<?php echo $ForceDropLink; ?>"><span class="bold">Forces</span></a><br /><?php
		if ($DropMineLink !== null) { ?>
			<a href="<?php echo $DropMineLink; ?>">
				<span class="bold">[X]</span>
			</a><?php
		} ?>Mines : <?php echo $ThisShip->getMines(); ?>/<?php echo $ThisShip->getMaxMines(); ?><br /><?php

		if ($DropCDLink !== null) { ?>
			<a href="<?php echo $DropCDLink; ?>">
				<span class="bold">[X]</span>
			</a><?php
		} ?>Combat : <span id="cds"><?php echo get_colored_text_range($ThisShip->getCDs(), $ThisShip->getMaxCDs(), number_format($ThisShip->getCDs()) . '/' . number_format($ThisShip->getMaxCDs())); ?></span><br /><?php

		if ($DropSDLink !== null) { ?>
			<a href="<?php echo $DropSDLink; ?>">
				<span class="bold">[X]</span>
			</a><?php
		} ?>Scout : <?php echo $ThisShip->getSDs(); ?>/<?php echo $ThisShip->getMaxSDs(); ?><br />
		<br />
		<a href="<?php echo $CargoJettisonLink; ?>"><span class="bold">Cargo Holds (<?php echo $ThisShip->getCargoHolds(); ?>/<?php echo $ThisShip->getMaxCargoHolds(); ?>)</span></a><br />
		<?php
		if ($ThisShip->hasCargo()) {
			foreach ($ThisShip->getCargo() as $GoodID => $GoodAmount) {
				$Good = TradeGood::get($GoodID);
				echo $Good->getImageHTML(); ?> : <?php echo $GoodAmount; ?><br /><?php
			}
		} ?>
		Empty : <?php echo $ThisShip->getEmptyHolds(); ?><br /><br />
		<a href="<?php echo $WeaponReorderLink; ?>"><span class="bold">Weapons</span></a>&nbsp;<a href="weapon_list.php" target="_blank"><img src="images/silk/help.png" width="16" height="16" alt="Weapon List" title="Weapon List"/></a><br /><?php
		if ($ThisShip->hasWeapons()) { ?>
			<div class="wep_drop1" id="hide-show" onclick="toggleWepD('<?php echo $ThisPlayer->getToggleWeaponHidingHREF(true); ?>');">
				<a href="<?php echo $ThisPlayer->getToggleWeaponHidingHREF(); ?>" onclick="this.href='javascript:void(0)';">
					Show/Hide (<?php echo $ThisShip->getNumWeapons(); ?>)<br />
				</a>
				<span class="wep1"<?php if (!$ThisPlayer->isDisplayWeapons()) { ?> style="display: none;"<?php } ?>><?php
					ShipWeaponsRenderer::renderList($ThisShip); ?>
				</span>
			</div><?php
		}
		ShipWeaponsRenderer::renderSummary($ThisShip); ?><br /><?php
		if (ENABLE_BETA) {
			?><a href="<?php echo Globals::getBetaFunctionsHREF(); ?>"><span class="bold">Beta Functions</span></a><?php
		}
	}

}
