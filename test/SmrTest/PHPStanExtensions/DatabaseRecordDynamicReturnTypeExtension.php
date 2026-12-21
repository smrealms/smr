<?php declare(strict_types=1);

namespace SmrTest\PHPStanExtensions;

use Override;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\AutowiredService;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use Smr\DatabaseRecord;

/**
 * Narrows DatabaseRecord getter return types from an inferred row shape.
 *
 * DatabaseRecordTypeResolver contains the shared validation and inference.
 * When inference finds an invalid field access, this adapter falls back to the
 * declared getter type. DatabaseRecordRule reports the precise diagnostic.
 */
#[AutowiredService]
class DatabaseRecordDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension {

	#[Override]
	public function getClass(): string {
		return DatabaseRecord::class;
	}

	#[Override]
	public function isMethodSupported(MethodReflection $methodReflection): bool {
		return true;
	}

	#[Override]
	public function getTypeFromMethodCall(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope,
	): ?Type {
		try {
			return DatabaseRecordTypeResolver::resolve($methodReflection, $methodCall, $scope);
		} catch (DatabaseRecordTypeException) {
			return CallArgumentResolver::resolve(
				$methodReflection,
				$methodCall,
				$scope,
			)->getParametersAcceptor()->getReturnType();
		}
	}

}
