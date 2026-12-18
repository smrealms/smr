<?php declare(strict_types=1);

namespace Smr\Pages\Shared;

use Smr\Ship;

class ShipWeaponsRenderer {

	public static function renderList(Ship $ship): void {
		?>
		<span class="weaponList"><?php
			if ($ship->hasWeapons()) {
				foreach ($ship->getWeapons() as $weapon) {
					echo $weapon->getName(); ?><br /><?php
				}
			} else { ?>None<br /><?php } ?>
		</span><?php
	}

	public static function renderSummary(Ship $ship): void {
		?>Open : <?php echo $ship->getOpenWeaponSlots(); ?><br />
		Total Damage: (<?php echo $ship->getTotalShieldDamage(); ?>/<?php echo $ship->getTotalArmourDamage(); ?>)<br />
		Power Used: <?php echo $ship->getPowerUsed(); ?>/<?php echo $ship->getType()->getMaxPower(); ?><br /><?php
	}

}
