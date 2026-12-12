<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\Type;
use yii\base\DynamicModel;
use yii\base\Model;
use yii\db\BaseActiveRecord;

/**
 * Checks how the attributes of models resolve: against their declared properties and as their `ArrayAccess` elements.
 */
final class ModelAnalyzer
{
    /**
     * The `ArrayAccess` methods of models that resolve the elements as properties, and the classes that declare them.
     */
    private const ELEMENT_METHODS = [
        'offsetExists' => [Model::class, BaseActiveRecord::class],
        'offsetGet' => [Model::class],
    ];

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(ExpressionTypeAnalyzer $expressionTypeAnalyzer)
    {
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    /**
     * Returns the model class of the expression to check attributes against, or `null` when there's no single one or
     * its attributes can't be checked.
     */
    public function resolveModelClassForAttributeChecks(Expr $expr, Scope $scope): ?ClassReflection
    {
        $classReflection = $this->expressionTypeAnalyzer->getSingleClassReflectionOf(
            $expr,
            $scope,
            Model::class
        );

        return $this->shouldSkipAttributeExistenceCheck($classReflection) ? null : $classReflection;
    }

    /**
     * Whether the models of the type resolve their `ArrayAccess` elements as their properties, i.e. don't override
     * `offsetExists()` or `offsetGet()`.
     */
    public function hasPropertiesAsElements(Type $modelType): bool
    {
        foreach ($modelType->getObjectClassReflections() as $classReflection) {
            if (!$this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, Model::class)) {
                continue;
            }

            foreach (self::ELEMENT_METHODS as $methodName => $declaringClasses) {
                $declaringClass = $classReflection->getNativeMethod($methodName)->getDeclaringClass();
                if (!in_array($declaringClass->getName(), $declaringClasses, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Checks whether the attributes of the model can't be checked for existence: when its class is unknown, or when
     * it's a `DynamicModel`, which defines its attributes at runtime with `defineAttribute()`.
     *
     * @phpstan-assert-if-false ClassReflection $classReflection
     */
    public function shouldSkipAttributeExistenceCheck(?ClassReflection $classReflection): bool
    {
        if ($classReflection === null) {
            return true;
        }

        return $this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, DynamicModel::class);
    }
}
