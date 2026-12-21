<?php declare(strict_types=1);

namespace SmrTest\PHPStanExtensions;

use Override;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\AutowiredService;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use Smr\Database;
use staabm\PHPStanDba\Extensions\DoctrineConnectionExecuteQueryDynamicReturnTypeExtension;

/**
 * Adapts phpstan-dba's Doctrine query inference for Database::read().
 *
 * The proxy infers the underlying Doctrine result type. This extension wraps
 * that type in DatabaseResultObjectType so later SMR-specific extensions can
 * infer record() and records() field shapes.
 */
#[AutowiredService]
class DatabaseReadDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension {

	#[Override]
	public function getClass(): string {
		return Database::class;
	}

	#[Override]
	public function isMethodSupported(MethodReflection $methodReflection): bool {
		return $methodReflection->getName() === 'read';
	}

	#[Override]
	public function getTypeFromMethodCall(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope,
	): ?Type {
		$proxy = new DoctrineConnectionExecuteQueryDynamicReturnTypeExtension();
		$type = $proxy->getTypeFromMethodCall($methodReflection, $methodCall, $scope);
		if ($type === null) {
			// The query is not resolvable, so we cannot reason further about
			// the result of the query.
			return null;
		}
		return new DatabaseResultObjectType($type);
	}

}
