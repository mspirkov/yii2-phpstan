<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\DbConnectionComponentResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryAttributeTypeResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryColumnResolver;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\NullType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Resolves `ActiveQuery::sum()` and `ActiveQuery::average()` to the types in which the drivers return the result for
 * the type of the model attribute they are called with.
 *
 * @internal
 */
final class ActiveQuerySumAverageDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private const METHOD_AVERAGE = 'average';
    private const METHOD_SUM = 'sum';

    /** @var list<string> the methods through which `sum()` and `average()` run the query */
    private const QUERY_METHODS = ['createCommand', 'queryScalar'];

    private const COLUMN_ARG_POSITION = 0;
    private const DB_ARG_POSITION = 1;

    private DbConnectionAnalyzer $dbConnectionAnalyzer;

    private DbConnectionComponentResolver $dbConnectionComponentResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private QueryAnalyzer $queryAnalyzer;

    private QueryAttributeTypeResolver $queryAttributeTypeResolver;

    private QueryColumnResolver $queryColumnResolver;

    public function __construct(
        DbConnectionAnalyzer $dbConnectionAnalyzer,
        DbConnectionComponentResolver $dbConnectionComponentResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        QueryAnalyzer $queryAnalyzer,
        QueryAttributeTypeResolver $queryAttributeTypeResolver,
        QueryColumnResolver $queryColumnResolver
    ) {
        $this->dbConnectionAnalyzer = $dbConnectionAnalyzer;
        $this->dbConnectionComponentResolver = $dbConnectionComponentResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->queryAnalyzer = $queryAnalyzer;
        $this->queryAttributeTypeResolver = $queryAttributeTypeResolver;
        $this->queryColumnResolver = $queryColumnResolver;
    }

    public function getClass(): string
    {
        return ActiveQuery::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        if (!in_array($methodReflection->getName(), [self::METHOD_AVERAGE, self::METHOD_SUM], true)) {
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

        $columnArg = $methodCall->getArgs()[self::COLUMN_ARG_POSITION] ?? null;
        $column = $this->queryColumnResolver->resolveArgument($columnArg, $scope);
        $valueType = $this->resolveValueType(
            $methodReflection->getName(),
            $this->queryAttributeTypeResolver->findAttributeType($queryType, $column, $scope),
            $this->dbConnectionAnalyzer->areIntegersNative($connectionIds, $scope)
        );

        if ($valueType === null) {
            return null;
        }

        // An aggregate returns `NULL` when there are no values
        $types = [$valueType, new NullType()];

        // `emulateExecution()` makes the result an integer `0` on any connection
        if ($this->queryAnalyzer->canEmulateExecution($methodCall->var, $scope)) {
            $types[] = new ConstantIntegerType(0);
        }

        return TypeCombinator::union(...$types);
    }

    /**
     * Returns the type of the result other than `NULL`, or `null` when it's unknown.
     */
    private function resolveValueType(string $methodName, ?Type $attributeType, TrinaryLogic $areIntegersNative): ?Type
    {
        $attributeType = $attributeType === null ? null : TypeCombinator::removeNull($attributeType);
        if ($attributeType !== null && $attributeType->isInteger()->yes()) {
            return $this->resolveIntegerAttribute($methodName, $areIntegersNative);
        }

        // Such a connection returns all numbers as strings
        if ($areIntegersNative->no()) {
            return new StringType();
        }

        if ($attributeType === null) {
            return null;
        }

        // A string attribute is most often a decimal, returned as a string, but MySQL sums the numbers in a text column
        // as floats. The string isn't always numeric, e.g. for `interval` and `NaN` in PostgreSQL
        return $attributeType->isString()->or($attributeType->isFloat())->yes()
            ? TypeCombinator::union(new FloatType(), new StringType())
            : null;
    }

    private function resolveIntegerAttribute(string $methodName, TrinaryLogic $areIntegersNative): Type
    {
        $numericStringType = TypeCombinator::intersect(new StringType(), new AccessoryNumericStringType());
        if ($areIntegersNative->no()) {
            return $numericStringType;
        }

        // MySQL and PostgreSQL, the drivers with native integers, average integers to a decimal, returned as a string
        if ($methodName === self::METHOD_AVERAGE && $areIntegersNative->yes()) {
            return $numericStringType;
        }

        // MySQL sums integers to a decimal, and PostgreSQL to an integer or a decimal by the size of the column
        return TypeCombinator::union(new IntegerType(), $numericStringType);
    }
}
