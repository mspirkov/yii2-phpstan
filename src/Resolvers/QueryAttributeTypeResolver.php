<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectPropertyAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\db\ActiveRecord;

/**
 * Resolves the type of a model attribute whose value a query returns directly, without populating the model.
 *
 * @internal
 */
final class QueryAttributeTypeResolver
{
    private const METHOD_ATTRIBUTES = 'attributes';

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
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

        // Such a model may have attributes that aren't columns of the table
        $attributeMethods = [self::METHOD_ATTRIBUTES];
        if (!$this->expressionTypeAnalyzer->hasMethodsOf($modelClass, ActiveRecord::class, $attributeMethods)) {
            return [];
        }

        $names = [];
        foreach ($modelClass->getAncestors() as $class) {
            foreach ($class->getPropertyTags() as $name => $tag) {
                $type = $this->findAttributeType($queryType, $name, $scope);
                if ($type === null || !$tag->isReadable()) {
                    continue;
                }

                if (!$this->isAccessorProperty($modelClass, $name, $type, $tag->isWritable())) {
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

    /**
     * Whether the property comes from a getter, e.g. of a relation, or a setter rather than from a column.
     */
    private function isAccessorProperty(
        ClassReflection $modelClass,
        string $name,
        Type $type,
        bool $isWritable
    ): bool {
        // `BaseActiveRecord::__set()` never calls a setter for a column
        if ($this->baseObjectPropertyAnalyzer->hasPropertySetter($modelClass, $name)) {
            return true;
        }

        if (!$this->baseObjectPropertyAnalyzer->hasPropertyGetter($modelClass, $name)) {
            return false;
        }

        // A writable scalar without a setter is a column, whose getter `BaseActiveRecord::__get()` never calls
        return !$isWritable || !TypeCombinator::removeNull($type)->isScalar()->yes();
    }
}
