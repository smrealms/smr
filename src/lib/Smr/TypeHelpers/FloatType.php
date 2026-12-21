<?php declare(strict_types=1);

namespace Smr\TypeHelpers;

use Override;

/**
 * @extends Type<float>
 */
final class FloatType extends Type {

	#[Override]
	public function accepts(mixed $value): bool {
		return is_float($value);
	}

	#[Override]
	public function name(): string {
		return 'float';
	}

}
