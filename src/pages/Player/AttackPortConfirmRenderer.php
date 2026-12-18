<?php declare(strict_types=1);

namespace Smr\Pages\Player;

use Smr\Epoch;
use Smr\Pages\Shared\CombatPreviewRenderer;
use Smr\Player;
use Smr\Port;

class AttackPortConfirmRenderer {

	/**
	 * @param array<int, Player> $EligibleAttackers
	 */
	public static function render(
		string $PortAttackHREF,
		Port $Port,
		array $EligibleAttackers,
		Player $ThisPlayer,
	): void {
		?>
		<span class="red">WARNING WARNING</span> port assault about to commence!!<br />

		<br />
		Suddenly, sirens sound and warning lights flash as your onboard sensors detect
		that the port has enough defensive firepower to reduce your ship to space debris.
		Without an armada behind you, the outcome may not be pleasant.
		<a href="<?php echo WIKI_URL; ?>/game-guide/combat#ports" target="_blank"><img src="images/silk/help.png" width="16" height="16" alt="Wiki Link" title="Goto SMR Wiki: Port Combat"/></a>
		<br /><br />
		<span class="red"><?php
		if ($Port->isUnderAttack()) { ?>
			The port is under attack and has activated its distress beacon!<br />
			Federal reinforcements will arrive to defend the port in
			<?php echo format_time($Port->getReinforceTime() - Epoch::time()) . '.'; ?>
			<br /><br /><?php
		} elseif ($Port->getReinforcePercent() > 0) { ?>
			Federal reinforcements are at <?php echo ICeil($Port->getReinforcePercent() * 100); ?>% strength!<?php
		} ?>
		</span>

		<p class="center"><a class="buttonA enemyExamine" href="<?php echo $PortAttackHREF; ?>">Attack Port (<?php echo TURNS_TO_SHOOT_PORT; ?>)</a></p>
		<?php
		CombatPreviewRenderer::render(
			fleets: ['Attackers' => $EligibleAttackers, 'Defenders' => [$Port]],
			viewer: $ThisPlayer,
			hasScanner: $ThisPlayer->getShip()->hasScanner(),
			separateScales: true,
		);
		?>
		<?php
	}

}
