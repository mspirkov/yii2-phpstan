<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use Closure;
use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\TypeFactory;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryColumnResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryExpressionTypeResolver;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Resolves `ActiveQuery::column()` to an array of the model attribute or the SQL function that the query selects first,
 * in the form in which the connection returns it. It's a list, or has the keys that `indexBy()` sets.
 *
 * @internal
 *
 * @phpstan-import-type QueryContext from QueryExpressionTypeResolver
 */
final class ActiveQueryColumnDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private const METHOD_COLUMN = 'column';

    /** @var list<string> the methods through which `column()` runs the query */
    private const QUERY_METHODS = ['createCommand'];

    /** @var list<string> the lowercase names of the methods after which `select()` doesn't tell all the columns */
    private const UNKNOWN_COLUMN_METHODS = ['addselect', 'from', 'union', 'withquery'];

    private const METHOD_SELECT = 'select';

    private const DB_ARG_POSITION = 0;

    private DbConnectionAnalyzer $dbConnectionAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private QueryAnalyzer $queryAnalyzer;

    private QueryColumnResolver $queryColumnResolver;

    private QueryExpressionTypeResolver $queryExpressionTypeResolver;

    public function __construct(
        DbConnectionAnalyzer $dbConnectionAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        QueryAnalyzer $queryAnalyzer,
        QueryColumnResolver $queryColumnResolver,
        QueryExpressionTypeResolver $queryExpressionTypeResolver
    ) {
        $this->dbConnectionAnalyzer = $dbConnectionAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->queryAnalyzer = $queryAnalyzer;
        $this->queryColumnResolver = $queryColumnResolver;
        $this->queryExpressionTypeResolver = $queryExpressionTypeResolver;
    }

    public function getClass(): string
    {
        return ActiveQuery::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        if ($methodReflection->getName() !== self::METHOD_COLUMN) {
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

        $query = $methodCall->var;
        $context = [
            'queryType' => $scope->getType($query),
            'connection' => $connection,
            'isGrouped' => $this->queryAnalyzer->isGrouped($query, $scope),
            'canHaveForeignRows' => $this->queryAnalyzer->canHaveForeignRows($query, $scope),
        ];

        $firstColumn = $this->queryColumnResolver->resolveFirstColumn($query, $scope);
        $indexType = $this->queryAnalyzer->findIndexType($query, $scope);
        if ($indexType !== null && $indexType->isNull()->yes()) {
            return TypeFactory::createList($this->resolveColumnType($firstColumn, $context, $scope));
        }

        $indexColumns = $indexType === null ? [] : $indexType->getConstantStrings();
        if ($indexType !== null && count($indexColumns) === 1 && $indexType->isString()->yes()) {
            $columns = $this->resolveIndexedColumns($query, $indexColumns[0]->getValue(), $scope);
            $keyType = $this->resolveColumnType($columns['key'], $context, $scope);
            $valueType = $this->resolveColumnType($columns['value'], $context, $scope);
        } else {
            $keyType = $this->resolveClosureKeyType($indexType, $scope);
            $valueType = $this->resolveColumnType($firstColumn, $context, $scope);
        }

        return TypeFactory::createArray($keyType, $valueType, false);
    }

    /**
     * @return array{key: string|null, value: string|null}
     */
    private function resolveIndexedColumns(Expr $query, string $indexColumn, Scope $scope): array
    {
        $calls = $this->queryAnalyzer->findCallsAfterFind($query, $scope) ?? [];
        if (array_intersect(self::UNKNOWN_COLUMN_METHODS, array_keys($calls)) !== []) {
            return ['key' => null, 'value' => null];
        }

        return $this->queryColumnResolver->resolveIndexedColumns(
            $calls[self::METHOD_SELECT][0] ?? null,
            $indexColumn,
            $scope
        );
    }

    /**
     * Returns the type of the keys that the closure passed to `indexBy()` returns, `mixed` when it's anything else.
     */
    private function resolveClosureKeyType(?Type $indexType, Scope $scope): Type
    {
        if ($indexType === null || !$this->expressionTypeAnalyzer->isTypeOf($indexType, Closure::class)) {
            return new MixedType();
        }

        return ParametersAcceptorSelector::combineAcceptors(
            $indexType->getCallableParametersAcceptors($scope)
        )->getReturnType();
    }

    /**
     * Returns the type of the values of the column, `mixed` when it's unknown.
     *
     * @param QueryContext $context
     */
    private function resolveColumnType(?string $column, array $context, Scope $scope): Type
    {
        $value = $this->queryExpressionTypeResolver->resolve($column, $context, $scope);
        if ($value['valueType'] === null) {
            return new MixedType();
        }

        return $value['isNullable'] ? TypeCombinator::addNull($value['valueType']) : $value['valueType'];
    }
}
