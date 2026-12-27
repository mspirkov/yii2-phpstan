<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectPropertyAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\TypeFactory;
use PHPStan\Analyser\Scope;
use PHPStan\TrinaryLogic;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\db\ActiveRecord;

/**
 * Resolves the type of a model attribute whose value a query returns directly, without populating the model.
 *
 * @internal
 *
 * @phpstan-import-type DbConnection from DbConnectionAnalyzer
 */
final class QueryAttributeTypeResolver
{
    private const METHOD_ATTRIBUTES = 'attributes';

    private ActiveRecordAttributeTypeResolver $activeRecordAttributeTypeResolver;

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ActiveRecordAttributeTypeResolver $activeRecordAttributeTypeResolver,
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->activeRecordAttributeTypeResolver = $activeRecordAttributeTypeResolver;
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    /**
     * Returns the type that the model of the `ActiveQuery` declares for the column, or `null` when the column, given as
     * `null`, the model or the attribute is unknown.
     */
    public function findAttributeType(Type $queryType, ?string $column, Scope $scope): ?Type
    {
        $modelClass = $this->activeRecordRelationAnalyzer->resolveQueryModelClass($queryType);
        if ($modelClass === null || $column === null) {
            return null;
        }

        // A property that the class itself declares isn't an attribute
        $modelType = new ObjectType($modelClass->getName());
        if ($this->baseObjectPropertyAnalyzer->hasDeclaredProperty($modelType, $column)) {
            return null;
        }

        return $this->baseObjectPropertyAnalyzer->findPublicReadableType($modelType, $column, $scope);
    }

    /**
     * Returns the names of the attributes that the model of the `ActiveQuery` declares in `@property` and
     * `@property-read` tags, which stand for the columns of its table. Empty when the columns are unknown.
     *
     * @return list<string>
     */
    public function findAttributeNames(Type $queryType, Scope $scope): array
    {
        $modelClass = $this->activeRecordRelationAnalyzer->resolveQueryModelClass($queryType);
        if ($modelClass === null) {
            return [];
        }

        $hasYiiAttributes = $this->expressionTypeAnalyzer->hasMethodsOf(
            $modelClass,
            ActiveRecord::class,
            [self::METHOD_ATTRIBUTES]
        );

        // Such a model may have attributes that aren't columns of the table
        if (!$hasYiiAttributes) {
            return [];
        }

        $names = [];
        foreach ($modelClass->getAncestors() as $class) {
            foreach (array_keys($class->getPropertyTags()) as $name) {
                if ($this->activeRecordAttributeTypeResolver->findType($modelClass, $name, $scope) !== null) {
                    $names[$name] = $name;
                }
            }
        }

        return array_values($names);
    }

    /**
     * Returns the type in which the connection returns a value of the attribute other than `NULL`, or `null` when it's
     * unknown.
     *
     * @param Type|null $attributeType `null` for an unknown attribute
     */
    public function resolveValueType(?Type $attributeType, TrinaryLogic $areIntegersNative): ?Type
    {
        $attributeType = $attributeType === null ? null : TypeCombinator::removeNull($attributeType);
        if ($attributeType !== null && $attributeType->isString()->yes()) {
            return $attributeType;
        }

        if ($attributeType !== null && $attributeType->isInteger()->yes()) {
            $numericStringType = TypeFactory::createNumericString();
            if ($areIntegersNative->no()) {
                return $numericStringType;
            }

            return $areIntegersNative->yes()
                ? $attributeType
                : TypeCombinator::union($attributeType, $numericStringType);
        }

        // The drivers differ in how they return the other types, e.g. booleans, but not in this case
        return $areIntegersNative->no() ? new StringType() : null;
    }

    /**
     * Returns the type in which the connection returns the sum of the attribute's values other than `NULL`, or `null`
     * when it's unknown.
     *
     * @param Type|null $attributeType `null` for an unknown attribute
     * @param DbConnection $connection
     */
    public function resolveSumType(?Type $attributeType, array $connection): ?Type
    {
        if (!$this->isIntegerAttribute($attributeType)) {
            return $this->resolveDecimalAggregateType($attributeType, $connection['areIntegersNative']);
        }

        $numericStringType = TypeFactory::createNumericString();

        // MySQL sums integers to a decimal, returned as a string, and PostgreSQL to an integer or a decimal by the size
        // of the column
        $isDecimal = $connection['driverName'] === DbConnectionAnalyzer::DRIVER_MYSQL;

        return $isDecimal || $connection['areIntegersNative']->no()
            ? $numericStringType
            : TypeCombinator::union(new IntegerType(), $numericStringType);
    }

    /**
     * Returns the same as `resolveSumType()` for the average.
     *
     * @param Type|null $attributeType `null` for an unknown attribute
     * @param DbConnection $connection
     */
    public function resolveAverageType(?Type $attributeType, array $connection): ?Type
    {
        if (!$this->isIntegerAttribute($attributeType)) {
            return $this->resolveDecimalAggregateType($attributeType, $connection['areIntegersNative']);
        }

        $numericStringType = TypeFactory::createNumericString();

        // MySQL and PostgreSQL, the drivers with native integers, average integers to a decimal, returned as a string
        $isDecimal = $connection['driverName'] === DbConnectionAnalyzer::DRIVER_MYSQL;

        return !$isDecimal && $connection['areIntegersNative']->maybe()
            ? TypeCombinator::union(new IntegerType(), $numericStringType)
            : $numericStringType;
    }

    private function isIntegerAttribute(?Type $attributeType): bool
    {
        return $attributeType !== null && TypeCombinator::removeNull($attributeType)->isInteger()->yes();
    }

    /**
     * Returns the type of the sum and the average of values that aren't all integers.
     */
    private function resolveDecimalAggregateType(?Type $attributeType, TrinaryLogic $areIntegersNative): ?Type
    {
        // Such a connection returns all numbers as strings
        if ($areIntegersNative->no()) {
            return new StringType();
        }

        if ($attributeType === null) {
            return null;
        }

        // A string attribute is most often a decimal, returned as a string, but MySQL sums the numbers in a text column
        // as floats. The string isn't always numeric, e.g. for `interval` and `NaN` in PostgreSQL
        $numberType = TypeCombinator::union(new FloatType(), new IntegerType(), new StringType());

        return $numberType->isSuperTypeOf(TypeCombinator::removeNull($attributeType))->yes()
            ? TypeCombinator::union(new FloatType(), new StringType())
            : null;
    }
}
