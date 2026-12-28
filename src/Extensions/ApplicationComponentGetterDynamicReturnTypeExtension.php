<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ApplicationConfigAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ComponentGetterResolver;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\base\Application;

/**
 * Resolves a getter of an application that only returns `$this->get()` for a component, like `getMailer()`, to the
 * class that the application configs of the file set for the component, as for `get()`. What the declared return type
 * knows beyond that class is kept, e.g. the identity class of `yii\web\User<TIdentity>` from `yiiAppTypes`.
 *
 * @internal
 */
final class ApplicationComponentGetterDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private ApplicationConfigAnalyzer $applicationConfigAnalyzer;

    private ComponentGetterResolver $componentGetterResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ApplicationConfigAnalyzer $applicationConfigAnalyzer,
        ComponentGetterResolver $componentGetterResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->applicationConfigAnalyzer = $applicationConfigAnalyzer;
        $this->componentGetterResolver = $componentGetterResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    public function getClass(): string
    {
        return Application::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        // Whether the method is a getter depends on its body, which can only be tracked with the scope of the call
        return $methodReflection->getDeclaringClass()->hasNativeMethod($methodReflection->getName());
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope
    ): ?Type {
        // The method of a union is declared by its first class, so the getter is read from each class of the union
        $calledType = TypeCombinator::intersect($scope->getType($methodCall->var), new ObjectWithoutClassType());

        $types = [];
        foreach ($calledType->getObjectClassReflections() as $classReflection) {
            // PHPStan resolves the method of a class other than an application itself and adds its type
            if (!$this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, Application::class)) {
                continue;
            }

            $type = $this->resolveGetterType($classReflection, $methodReflection->getName(), $scope);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        $declaredType = ParametersAcceptorSelector::selectFromArgs(
            $scope,
            $methodCall->getArgs(),
            $methodReflection->getVariants()
        )->getReturnType();

        return $this->expressionTypeAnalyzer->narrowIfCompatible(TypeCombinator::union(...$types), $declaredType);
    }

    private function resolveGetterType(ClassReflection $classReflection, string $methodName, Scope $scope): ?Type
    {
        $getter = $this->componentGetterResolver->resolve($classReflection, $methodName, $scope);
        if ($getter === null) {
            return null;
        }

        $type = $this->applicationConfigAnalyzer->resolveComponentType($getter['id'], $scope);
        if ($type === null) {
            return null;
        }

        return $getter['nullable'] ? TypeCombinator::addNull($type) : $type;
    }
}
