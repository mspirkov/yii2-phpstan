<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ComponentBehaviorAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use MSpirkov\Yii2\PHPStan\Types\ComponentWithBehaviorsType;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\SpecifiedTypes;
use PHPStan\Analyser\TypeSpecifier;
use PHPStan\Analyser\TypeSpecifierAwareExtension;
use PHPStan\Analyser\TypeSpecifierContext;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\MethodTypeSpecifyingExtension;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use yii\base\Behavior;
use yii\base\Component;

/**
 * Tracks the behaviors that `attachBehavior()`, `attachBehaviors()`, `detachBehavior()` and `detachBehaviors()` attach
 * to a component and detach from it, as a `ComponentWithBehaviorsType` in the type of the component.
 *
 * @internal
 */
final class ComponentBehaviorTypeSpecifyingExtension implements MethodTypeSpecifyingExtension, TypeSpecifierAwareExtension
{
    private const METHOD_ATTACH_BEHAVIOR = 'attachBehavior';
    private const METHOD_ATTACH_BEHAVIORS = 'attachBehaviors';
    private const METHOD_DETACH_BEHAVIOR = 'detachBehavior';
    private const METHOD_DETACH_BEHAVIORS = 'detachBehaviors';

    private const METHODS = [
        self::METHOD_ATTACH_BEHAVIOR,
        self::METHOD_ATTACH_BEHAVIORS,
        self::METHOD_DETACH_BEHAVIOR,
        self::METHOD_DETACH_BEHAVIORS,
    ];

    private ComponentBehaviorAnalyzer $componentBehaviorAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private TypeSpecifier $typeSpecifier;

    public function __construct(
        ComponentBehaviorAnalyzer $componentBehaviorAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver
    ) {
        $this->componentBehaviorAnalyzer = $componentBehaviorAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
    }

    public function setTypeSpecifier(TypeSpecifier $typeSpecifier): void
    {
        $this->typeSpecifier = $typeSpecifier;
    }

    public function getClass(): string
    {
        return Component::class;
    }

    public function isMethodSupported(
        MethodReflection $methodReflection,
        MethodCall $node,
        TypeSpecifierContext $context
    ): bool {
        // In the null context PHPStan specifies the types that hold after a call whatever it returns
        return $context->null() && in_array($methodReflection->getName(), self::METHODS, true);
    }

    public function specifyTypes(
        MethodReflection $methodReflection,
        MethodCall $node,
        Scope $scope,
        TypeSpecifierContext $context
    ): SpecifiedTypes {
        $type = $scope->getType($node->var);
        $newTypes = [];
        foreach (TypeUtils::flattenTypes($type) as $componentType) {
            $className = $this->findTrackedClassName($componentType);
            if ($className === null) {
                return new SpecifiedTypes();
            }

            $componentWithBehaviors = ComponentWithBehaviorsType::findIn($componentType);
            $behaviors = $this->resolveBehaviorsAfterCall(
                $methodReflection->getName(),
                $node,
                $scope,
                $componentWithBehaviors === null ? [] : $componentWithBehaviors->getBehaviors(),
                $this->getDeclaredBehaviorNames($componentType, $scope)
            );

            $typeWithoutBehaviors = ComponentWithBehaviorsType::removeFrom($componentType);
            $newTypes[] = $behaviors === []
                ? $typeWithoutBehaviors
                : TypeCombinator::intersect($typeWithoutBehaviors, new ComponentWithBehaviorsType($className, $behaviors));
        }

        $newType = TypeCombinator::union(...$newTypes);
        if ($newType->equals($type)) {
            return new SpecifiedTypes();
        }

        // Overwritten rather than intersected with the type before the call, which would keep a detached behavior
        return $this->typeSpecifier
            ->create($node->var, $newType, TypeSpecifierContext::createTruthy(), $scope)
            ->setAlwaysOverwriteTypes();
    }

    /**
     * The class of a component whose behaviors are tracked: a plain class or `$this`, which stays `$this` in an
     * intersection with the behaviors. Other types, like generic ones, aren't tracked.
     */
    private function findTrackedClassName(Type $type): ?string
    {
        $componentWithBehaviors = ComponentWithBehaviorsType::findIn($type);
        if ($componentWithBehaviors !== null) {
            return $componentWithBehaviors->getClassName();
        }

        $thisType = TypeUtils::findThisType($type);
        if ($thisType !== null) {
            return $thisType->getClassName();
        }

        $classNames = $type->getObjectClassNames();

        return count($classNames) === 1 && (new ObjectType($classNames[0]))->equals($type) ? $classNames[0] : null;
    }

    /**
     * @return list<string>
     */
    private function getDeclaredBehaviorNames(Type $componentType, Scope $scope): array
    {
        $component = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType($componentType, Component::class);

        $analyzer = $this->componentBehaviorAnalyzer;

        return $component === null ? [] : $analyzer->getDeclaredBehaviorNames($component, $scope);
    }

    /**
     * A behavior `behaviors()` declares is kept as `null` once detached, so that `getBehavior()` doesn't return it.
     *
     * @param array<array-key, Type> $behaviors
     * @param list<string> $declaredNames
     *
     * @return array<array-key, Type>
     */
    private function resolveBehaviorsAfterCall(
        string $methodName,
        MethodCall $node,
        Scope $scope,
        array $behaviors,
        array $declaredNames
    ): array {
        $args = $node->getArgs();
        if ($methodName === self::METHOD_DETACH_BEHAVIORS) {
            return array_fill_keys($declaredNames, new NullType());
        }

        if ($methodName === self::METHOD_ATTACH_BEHAVIORS) {
            return isset($args[0])
                ? $this->resolveBehaviorsAfterAttachingAll($behaviors, $scope->getType($args[0]->value), $declaredNames)
                : $behaviors;
        }

        $name = isset($args[0])
            ? $this->expressionValueResolver->getSingleStringValue($args[0]->value, $scope)
            : null;

        if ($name === null) {
            return $behaviors;
        }

        if ($methodName === self::METHOD_DETACH_BEHAVIOR) {
            if (in_array($name, $declaredNames, true)) {
                $behaviors[$name] = new NullType();

                return $behaviors;
            }

            unset($behaviors[$name]);

            return $behaviors;
        }

        return isset($args[1])
            ? $this->resolveBehaviorsAfterAttaching($behaviors, $name, $scope->getType($args[1]->value), $declaredNames)
            : $behaviors;
    }

    /**
     * @param array<array-key, Type> $behaviors
     * @param list<string> $declaredNames
     *
     * @return array<array-key, Type>
     */
    private function resolveBehaviorsAfterAttachingAll(
        array $behaviors,
        Type $definitionsType,
        array $declaredNames
    ): array {
        $constantArrays = $definitionsType->getConstantArrays();
        if (count($constantArrays) !== 1) {
            return $behaviors;
        }

        $definitionTypes = $constantArrays[0]->getValueTypes();
        foreach ($constantArrays[0]->getKeyTypes() as $i => $keyType) {
            // A behavior under an optional key may not be attached
            if ($constantArrays[0]->isOptionalKey($i)) {
                continue;
            }

            // Like `attachBehaviorInternal()`, an integer key attaches the behavior anonymously
            $name = $keyType->getValue();
            $behaviors = $this->resolveBehaviorsAfterAttaching(
                $behaviors,
                is_string($name) ? $name : null,
                $definitionTypes[$i],
                $declaredNames
            );
        }

        return $behaviors;
    }

    /**
     * A behavior `behaviors()` declares is kept as `Behavior` once replaced by one whose class can't be resolved, so that
     * `getBehavior()` doesn't return the declared one.
     *
     * @param array<array-key, Type> $behaviors
     * @param list<string> $declaredNames
     *
     * @return array<array-key, Type>
     */
    private function resolveBehaviorsAfterAttaching(
        array $behaviors,
        ?string $name,
        Type $definitionType,
        array $declaredNames
    ): array {
        $behaviorType = $this->expressionTypeAnalyzer->resolveYiiCreateObjectType($definitionType, Behavior::class);
        if ($name === null) {
            if ($behaviorType !== null) {
                $behaviors[] = $behaviorType;
            }

            return $behaviors;
        }

        if ($behaviorType === null && in_array($name, $declaredNames, true)) {
            $behaviorType = new ObjectType(Behavior::class);
        }

        if ($behaviorType === null) {
            unset($behaviors[$name]);
        } else {
            $behaviors[$name] = $behaviorType;
        }

        return $behaviors;
    }
}
