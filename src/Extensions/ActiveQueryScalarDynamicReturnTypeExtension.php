<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectPropertyAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\DbConnectionComponentResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryColumnResolver;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Resolves `ActiveQuery::scalar()` to the type of the model attribute that the query selects first, in the form in
 * which the connection returns it.
 *
 * @internal
 */
final class ActiveQueryScalarDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private const METHOD_SCALAR = 'scalar';

    /** @var list<string> the methods through which `scalar()` runs the query */
    private const QUERY_METHODS = ['createCommand'];

    private const DB_ARG_POSITION = 0;

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private DbConnectionAnalyzer $dbConnectionAnalyzer;

    private DbConnectionComponentResolver $dbConnectionComponentResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private QueryAnalyzer $queryAnalyzer;

    private QueryColumnResolver $queryColumnResolver;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        DbConnectionAnalyzer $dbConnectionAnalyzer,
        DbConnectionComponentResolver $dbConnectionComponentResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        QueryAnalyzer $queryAnalyzer,
        QueryColumnResolver $queryColumnResolver
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
        $this->dbConnectionAnalyzer = $dbConnectionAnalyzer;
        $this->dbConnectionComponentResolver = $dbConnectionComponentResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->queryAnalyzer = $queryAnalyzer;
        $this->queryColumnResolver = $queryColumnResolver;
    }

    public function getClass(): string
    {
        return ActiveQuery::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        if ($methodReflection->getName() !== self::METHOD_SCALAR) {
            return false;
        }

        // A query class that overrides the method, or declares its type in a `@method` tag, keeps its own type
        return $methodReflection->getDeclaringClass()->getName() === Query::class;
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope
    ): ?Type {
        $queryType = $scope->getType($methodCall->var);
        $queryClass = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType($queryType, ActiveQuery::class);
        if ($queryClass === null) {
            return null;
        }

        if (!$this->expressionTypeAnalyzer->hasMethodsOf($queryClass, ActiveQuery::class, self::QUERY_METHODS)) {
            return null;
        }

        $connectionIds = $this->dbConnectionComponentResolver->resolveQueryCall(
            $methodCall,
            self::DB_ARG_POSITION,
            $queryType,
            $scope
        );

        $attributeType = $this->findAttributeType($methodCall, $queryType, $scope);
        $valueType = $this->resolveValueType(
            $attributeType === null ? null : TypeCombinator::removeNull($attributeType),
            $this->dbConnectionAnalyzer->areIntegersNative($connectionIds, $scope)
        );

        if ($valueType === null) {
            return null;
        }

        // `false` when there are no rows
        $types = [$valueType, new ConstantBooleanType(false)];
        if ($this->canBeNull($attributeType, $methodCall->var, $scope)) {
            $types[] = new NullType();
        }

        return TypeCombinator::union(...$types);
    }

    private function canBeNull(?Type $attributeType, Expr $query, Scope $scope): bool
    {
        if ($attributeType === null || !$attributeType->isNull()->no()) {
            return true;
        }

        // `emulateExecution()` makes the result `null` whatever the column
        if ($this->queryAnalyzer->canEmulateExecution($query, $scope)) {
            return true;
        }

        return $this->queryAnalyzer->canHaveForeignRows($query, $scope);
    }

    /**
     * Returns the type of the selected attribute, or `null` when the attribute is unknown.
     */
    private function findAttributeType(MethodCall $methodCall, Type $queryType, Scope $scope): ?Type
    {
        $modelClass = $this->activeRecordRelationAnalyzer->resolveQueryModelClass($queryType);
        $column = $this->queryColumnResolver->resolveFirstColumn($methodCall->var, $scope);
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
     */
    private function resolveValueType(?Type $attributeType, TrinaryLogic $areIntegersNative): ?Type
    {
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
