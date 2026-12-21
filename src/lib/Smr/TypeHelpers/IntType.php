<?php declare(strict_types=1);

namespace Smr\TypeHelpers;

use Override;

/**
 * @extends Type<int>
 */
final class IntType extends Type {

	#[Override]
	public function accepts(mixed $value): bool {
		return is_int($value);
	}

	#[Override]
	public function name(): string {
		return 'int';
	}

}
