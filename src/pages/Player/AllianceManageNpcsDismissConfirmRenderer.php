<?php declare(strict_types=1);

namespace Smr\Pages\Player;

class AllianceManageNpcsDismissConfirmRenderer {

	public static function render(string $NpcName, string $DismissHREF, string $CancelHREF): void {
		?>
		<p>Do you really want to dismiss <?php echo $NpcName; ?> from your alliance?</p>
		<a class="buttonA" href="<?php echo $DismissHREF; ?>">Dismiss</a>
		&ensp;
		<a class="buttonA" href="<?php echo $CancelHREF; ?>">Cancel</a>
		<?php
	}

}
