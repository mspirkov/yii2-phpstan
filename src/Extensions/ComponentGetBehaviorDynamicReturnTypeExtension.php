<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ComponentBehaviorAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use MSpirkov\Yii2\PHPStan\Types\ComponentWithBehaviorsType;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use yii\base\Component;

/**
 * Resolves `getBehavior()` of a component to the class of the behavior attached under the name, or else of the one
 * that `behaviors()` declares, with the component as its owner.
 *
 * @internal
 */
final class ComponentGetBehaviorDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private ComponentBehaviorAnalyzer $componentBehaviorAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    public function __construct(
        ComponentBehaviorAnalyzer $componentBehaviorAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver
    ) {
        $this->componentBehaviorAnalyzer = $componentBehaviorAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
    }

    public function getClass(): string
    {
        return Component::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'getBehavior';
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope
    ): ?Type {
        $nameArg = $methodCall->getArgs()[0] ?? null;
        if ($nameArg === null) {
            return null;
        }

        $name = $this->expressionValueResolver->getSingleStringValue($nameArg->value, $scope);
        if ($name === null) {
            return null;
        }

        $types = [];
        foreach (TypeUtils::flattenTypes(TypeCombinator::removeNull($scope->getType($methodCall->var))) as $componentType) {
            $type = $this->findBehaviorType($componentType, $name, $scope);
            if ($type === null) {
                return null;
            }

            $types[] = $this->componentBehaviorAnalyzer->withOwner(
                $type,
                $this->getOwnerType($componentType, $methodReflection->getName(), $scope)
            );
        }

        return TypeCombinator::union(...$types);
    }

    private function findBehaviorType(Type $componentType, string $name, Scope $scope): ?Type
    {
        // A behavior attached or detached under the name replaces the one `behaviors()` declares
        $componentWithBehaviors = ComponentWithBehaviorsType::findIn($componentType);
        $attachedBehaviors = $componentWithBehaviors === null ? [] : $componentWithBehaviors->getBehaviors();
        if (array_key_exists($name, $attachedBehaviors)) {
            return $attachedBehaviors[$name];
        }

        $component = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType($componentType, Component::class);

        $analyzer = $this->componentBehaviorAnalyzer;

        return $component === null ? null : $analyzer->findDeclaredBehaviorType($component, $name, $scope);
    }

    /**
     * The owner that the declared return type `Behavior<static>` gives the behavior, e.g. `static(Post)` on `$this`.
     */
    private function getOwnerType(Type $componentType, string $methodName, Scope $scope): Type
    {
        $returnType = $componentType->getMethod($methodName, $scope)->getOnlyVariant()->getReturnType();

        return $this->componentBehaviorAnalyzer->getOwnerType(TypeCombinator::removeNull($returnType));
    }
}
