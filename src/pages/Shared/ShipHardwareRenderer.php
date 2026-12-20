<?php declare(strict_types=1);

namespace Smr\Pages\Shared;

use Smr\Player;

class ShipHardwareRenderer {

	public static function render(Player $player, ?string $hardwareLink = null, bool $ajax = false): void {
		$ship = $player->getShip();
		$attackRating = $ship->getAttackRating();
		$attack = get_colored_text_range(
			value: $attackRating <= $player->getSafeAttackRating() ? 1 : 0,
			maxValue: 1,
			text: number_format($attackRating),
		);
		$defenseRating = $ship->getDefenseRating();
		$defense = get_colored_text_range(
			value: $defenseRating,
			maxValue: $ship->getMaxDefenseRating(),
			text: number_format($defenseRating),
		);
		$shields = get_colored_text_range(
			value: $ship->getShields(),
			maxValue: $ship->getMaxShields(),
			text: number_format($ship->getShields()) . '/' . number_format($ship->getMaxShields()),
		);
		$armour = get_colored_text_range(
			value: $ship->getArmour(),
			maxValue: $ship->getMaxArmour(),
			text: number_format($ship->getArmour()) . '/' . number_format($ship->getMaxArmour()),
		);
		?>
		Rating : <span<?php if ($ajax) { ?> id="offense"<?php } ?>><?php echo $attack; ?></span>/<span<?php if ($ajax) { ?> id="defense"<?php } ?>><?php echo $defense; ?></span><br />
		Shields : <span<?php if ($ajax) { ?> id="shields"<?php } ?>><?php echo $shields; ?></span><br />
		Armour : <span<?php if ($ajax) { ?> id="armour"<?php } ?>><?php echo $armour; ?></span><br /><?php
		if ($hardwareLink !== null) { ?>
			<a href="<?php echo $hardwareLink; ?>">CIJSD</a><?php
		} else { ?>CIJSD<?php } ?> : <?php
		foreach ([HARDWARE_CLOAK, HARDWARE_ILLUSION, HARDWARE_JUMP, HARDWARE_SCANNER, HARDWARE_DCS] as $hardwareTypeID) {
			echo $ship->getHardware($hardwareTypeID) > 0 ? '*' : '-';
		} ?><br /><?php
	}

}
