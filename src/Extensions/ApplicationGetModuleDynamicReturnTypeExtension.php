<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ApplicationConfigAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\base\Application;

/**
 * Resolves `getModule()` of an application to the class that the application configs of the file set for the module,
 * also for the ID path of a nested module, nullable when `$load` is given and may be falsy.
 *
 * @internal
 */
final class ApplicationGetModuleDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private ApplicationConfigAnalyzer $applicationConfigAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    public function __construct(
        ApplicationConfigAnalyzer $applicationConfigAnalyzer,
        ExpressionValueResolver $expressionValueResolver
    ) {
        $this->applicationConfigAnalyzer = $applicationConfigAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
    }

    public function getClass(): string
    {
        return Application::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'getModule';
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope
    ): ?Type {
        $idArg = $methodCall->getArgs()[0] ?? null;
        if ($idArg === null) {
            return null;
        }

        $ids = $this->expressionValueResolver->getStringValues($idArg->value, $scope);
        if ($ids === []) {
            return null;
        }

        $types = [];
        foreach ($ids as $id) {
            $type = $this->applicationConfigAnalyzer->resolveModuleType($id, $scope);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        $type = TypeCombinator::union(...$types);

        return $this->canReturnNull($methodCall, $scope) ? TypeCombinator::addNull($type) : $type;
    }

    private function canReturnNull(MethodCall $methodCall, Scope $scope): bool
    {
        $loadArg = $methodCall->getArgs()[1] ?? null;

        // Without a truthy `$load`, `getModule()` returns `null` for a module that isn't loaded yet
        return $loadArg !== null && !$scope->getType($loadArg->value)->toBoolean()->isTrue()->yes();
    }
}
