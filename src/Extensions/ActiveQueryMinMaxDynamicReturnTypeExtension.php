<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\DbConnectionComponentResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryAttributeTypeResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryColumnResolver;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Resolves `ActiveQuery::min()` and `ActiveQuery::max()` to the type of the model attribute they are called with, in
 * the form in which the connection returns it.
 *
 * @internal
 */
final class ActiveQueryMinMaxDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private const METHOD_MAX = 'max';
    private const METHOD_MIN = 'min';

    /** @var list<string> the methods through which `min()` and `max()` run the query */
    private const QUERY_METHODS = ['createCommand', 'queryScalar'];

    private const COLUMN_ARG_POSITION = 0;
    private const DB_ARG_POSITION = 1;

    private DbConnectionAnalyzer $dbConnectionAnalyzer;

    private DbConnectionComponentResolver $dbConnectionComponentResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private QueryAttributeTypeResolver $queryAttributeTypeResolver;

    private QueryColumnResolver $queryColumnResolver;

    public function __construct(
        DbConnectionAnalyzer $dbConnectionAnalyzer,
        DbConnectionComponentResolver $dbConnectionComponentResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        QueryAttributeTypeResolver $queryAttributeTypeResolver,
        QueryColumnResolver $queryColumnResolver
    ) {
        $this->dbConnectionAnalyzer = $dbConnectionAnalyzer;
        $this->dbConnectionComponentResolver = $dbConnectionComponentResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->queryAttributeTypeResolver = $queryAttributeTypeResolver;
        $this->queryColumnResolver = $queryColumnResolver;
    }

    public function getClass(): string
    {
        return ActiveQuery::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        if (!in_array($methodReflection->getName(), [self::METHOD_MAX, self::METHOD_MIN], true)) {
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
        $valueType = $this->queryAttributeTypeResolver->resolveValueType(
            $this->queryAttributeTypeResolver->findAttributeType($queryType, $column, $scope),
            $this->dbConnectionAnalyzer->areIntegersNative($connectionIds, $scope)
        );

        // An aggregate always returns a row, with `NULL` when there are no values, so the result is never `false`
        return $valueType === null ? null : TypeCombinator::addNull($valueType);
    }
}
