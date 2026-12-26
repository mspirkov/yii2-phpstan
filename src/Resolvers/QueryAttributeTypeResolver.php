<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectPropertyAnalyzer;
use PHPStan\Analyser\Scope;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Resolves the type of a model attribute whose value a query returns directly, without populating the model.
 *
 * @internal
 */
final class QueryAttributeTypeResolver
{
    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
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
            $numericStringType = TypeCombinator::intersect(new StringType(), new AccessoryNumericStringType());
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
}
