<?php declare(strict_types=1);

namespace Smr\Combat\Results\Kill;

use Override;
use Smr\Force;
use Smr\Pages\Shared\CombatKillMessageRenderer;
use Smr\Ship;

final readonly class ForcesDestroyedByPlayer implements KillResultInterface {

	public function __construct(public Force $target, public Ship $killer) {}

	#[Override]
	public function render(CombatKillMessageRenderer $renderer): void {
		$renderer->renderForcesDestroyedByPlayer($this);
	}

}
