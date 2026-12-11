<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Resolvers\ConfigMethodArrayResolver;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\base\Behavior;

final class ComponentBehaviorAnalyzer
{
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
     * The behavior `behaviors()` declares under the name, with `null` when some of the arrays it can return lack it.
     * `null` when it isn't declared, since it can still be attached in other ways, e.g. by an `as <name>` config key,
     * or when `behaviors()` can't be resolved statically.
     */
    public function findDeclaredBehaviorType(ClassReflection $component, string $name): ?Type
    {
        $behaviorArrays = $this->configMethodArrayResolver->resolve($component, 'behaviors');
        if ($behaviorArrays === null) {
            return null;
        }

        $types = [];
        $canBeMissing = false;
        foreach ($behaviorArrays as $behaviors) {
            if (!array_key_exists($name, $behaviors)) {
                $canBeMissing = true;

                continue;
            }

            $type = $this->expressionTypeAnalyzer->resolveYiiCreateObjectType($behaviors[$name], Behavior::class);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        if ($types === []) {
            return null;
        }

        $type = TypeCombinator::union(...$types);

        return $canBeMissing ? TypeCombinator::addNull($type) : $type;
    }

    /**
     * @return list<string> the names `behaviors()` can declare, none when it can't be resolved statically
     */
    public function getDeclaredBehaviorNames(ClassReflection $component): array
    {
        $names = [];
        foreach ($this->configMethodArrayResolver->resolve($component, 'behaviors') ?? [] as $behaviors) {
            foreach (array_keys($behaviors) as $name) {
                if (is_string($name)) {
                    $names[$name] = true;
                }
            }
        }

        return array_keys($names);
    }
}
