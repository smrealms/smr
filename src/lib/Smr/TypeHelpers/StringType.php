<?php declare(strict_types=1);

namespace Smr\TypeHelpers;

use Override;

/**
 * @extends Type<string>
 */
final class StringType extends Type {

	#[Override]
	public function accepts(mixed $value): bool {
		return is_string($value);
	}

	#[Override]
	public function name(): string {
		return 'string';
	}

}
