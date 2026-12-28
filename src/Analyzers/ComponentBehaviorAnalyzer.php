<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Resolvers\ConfigMethodArrayResolver;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use yii\base\Behavior;

/**
 * Resolves the behaviors that `behaviors()` of a component declares, and gives behavior types their owner.
 *
 * @internal
 */
final class ComponentBehaviorAnalyzer
{
    private const BEHAVIOR_OWNER_TEMPLATE_NAME = 'T';

    private ConfigMethodArrayResolver $configMethodArrayResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ConfigMethodArrayResolver $configMethodArrayResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->configMethodArrayResolver = $configMethodArrayResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    /**
     * The behavior `behaviors()` declares under the name, or `null`, since it may be detached where the type of the
     * component doesn't show it, e.g. in `init()`. `null` when it isn't declared, since it can still be attached in
     * other ways, e.g. by an `as <name>` config key, or when `behaviors()` can't be resolved statically.
     */
    public function findDeclaredBehaviorType(ClassReflection $component, string $name, Scope $scope): ?Type
    {
        $behaviorArrays = $this->configMethodArrayResolver->resolve($component, 'behaviors', $scope);
        if ($behaviorArrays === null) {
            return null;
        }

        $types = [];
        foreach ($behaviorArrays as $behaviors) {
            if (!array_key_exists($name, $behaviors)) {
                continue;
            }

            $type = $this->expressionTypeAnalyzer->resolveYiiCreateObjectType($behaviors[$name], Behavior::class);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return $types === [] ? null : TypeCombinator::addNull(TypeCombinator::union(...$types));
    }

    /**
     * @return list<string> the names `behaviors()` can declare, none when it can't be resolved statically
     */
    public function getDeclaredBehaviorNames(ClassReflection $component, Scope $scope): array
    {
        $names = [];
        foreach ($this->configMethodArrayResolver->resolve($component, 'behaviors', $scope) ?? [] as $behaviors) {
            foreach (array_keys($behaviors) as $name) {
                if (is_string($name)) {
                    $names[$name] = true;
                }
            }
        }

        return array_keys($names);
    }

    /**
     * Gives each generic behavior class in the type the owner, the way `Behavior<static>`, the return type of
     * `getBehavior()`, does, e.g. `TimestampBehavior<Post>` for `TimestampBehavior`. A class that can't have the owner
     * keeps the owner it declares.
     */
    public function withOwner(Type $behaviorType, Type $ownerType): Type
    {
        $types = [];
        foreach (TypeUtils::flattenTypes($behaviorType) as $type) {
            $types[] = $this->findTypeWithOwner($type, $ownerType) ?? $type;
        }

        return TypeCombinator::union(...$types);
    }

    /**
     * Returns the owner of the behavior type, the `T` of `Behavior<T>`.
     */
    public function getOwnerType(Type $behaviorType): Type
    {
        return $behaviorType->getTemplateType(Behavior::class, self::BEHAVIOR_OWNER_TEMPLATE_NAME);
    }

    private function findTypeWithOwner(Type $behaviorType, Type $ownerType): ?Type
    {
        $classReflections = $behaviorType->getObjectClassReflections();
        if (count($classReflections) !== 1 || !$classReflections[0]->isGeneric()) {
            return null;
        }

        // Type arguments given explicitly are kept
        $className = $classReflections[0]->getName();
        if (!(new ObjectType($className))->equals($behaviorType)) {
            return null;
        }

        // `T` of `Behavior` in terms of the class's own template types, so that they're inferred from the owner
        $templateTypes = array_values($classReflections[0]->getTemplateTypeMap()->getTypes());
        $ownerTemplateType = $this->getOwnerType(new GenericObjectType($className, $templateTypes));
        $inferredTypes = $ownerTemplateType->inferTemplateTypes($ownerType);
        if ($inferredTypes->isEmpty()) {
            return null;
        }

        $types = [];
        foreach ($classReflections[0]->getTemplateTags() as $name => $templateTag) {
            $types[] = $inferredTypes->getType($name) ?? $templateTag->getDefault() ?? $templateTag->getBound();
        }

        return new GenericObjectType($className, $types);
    }
}
