<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryAttributeTypeResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryColumnResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryExpressionTypeResolver;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\NullType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Resolves `ActiveQuery::sum()` and `ActiveQuery::average()` to the types in which the drivers return the result for
 * the type of the model attribute or the SQL function they are called with.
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

    private QueryAnalyzer $queryAnalyzer;

    private QueryAttributeTypeResolver $queryAttributeTypeResolver;

    private QueryColumnResolver $queryColumnResolver;

    private QueryExpressionTypeResolver $queryExpressionTypeResolver;

    public function __construct(
        DbConnectionAnalyzer $dbConnectionAnalyzer,
        QueryAnalyzer $queryAnalyzer,
        QueryAttributeTypeResolver $queryAttributeTypeResolver,
        QueryColumnResolver $queryColumnResolver,
        QueryExpressionTypeResolver $queryExpressionTypeResolver
    ) {
        $this->dbConnectionAnalyzer = $dbConnectionAnalyzer;
        $this->queryAnalyzer = $queryAnalyzer;
        $this->queryAttributeTypeResolver = $queryAttributeTypeResolver;
        $this->queryColumnResolver = $queryColumnResolver;
        $this->queryExpressionTypeResolver = $queryExpressionTypeResolver;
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
        $connection = $this->dbConnectionAnalyzer->resolveConnection(
            $methodCall,
            self::DB_ARG_POSITION,
            self::QUERY_METHODS,
            $scope
        );

        if ($connection === null) {
            return null;
        }

        // `null` is added in any case, so what makes the values nullable doesn't matter
        $context = [
            'queryType' => $scope->getType($methodCall->var),
            'connection' => $connection,
            'isGrouped' => false,
            'canHaveForeignRows' => false,
        ];

        $columnArg = $methodCall->getArgs()[self::COLUMN_ARG_POSITION] ?? null;
        $column = $this->queryColumnResolver->resolveArgument($columnArg, $scope);
        $declaredType = $this->queryExpressionTypeResolver->resolve($column, $context, $scope)['declaredType'];
        $valueType = $methodReflection->getName() === self::METHOD_SUM
            ? $this->queryAttributeTypeResolver->resolveSumType($declaredType, $connection)
            : $this->queryAttributeTypeResolver->resolveAverageType($declaredType, $connection);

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
}
