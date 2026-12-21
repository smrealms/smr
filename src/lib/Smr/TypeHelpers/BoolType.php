<?php declare(strict_types=1);

namespace Smr\TypeHelpers;

use Override;

/**
 * @extends Type<bool>
 */
final class BoolType extends Type {

	#[Override]
	public function accepts(mixed $value): bool {
		return is_bool($value);
	}

	#[Override]
	public function name(): string {
		return 'bool';
	}

}
