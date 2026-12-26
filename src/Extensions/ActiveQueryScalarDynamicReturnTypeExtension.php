<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\DbConnectionComponentResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryAttributeTypeResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryColumnResolver;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\NullType;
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

        $column = $this->queryColumnResolver->resolveFirstColumn($methodCall->var, $scope);
        $attributeType = $this->queryAttributeTypeResolver->findAttributeType($queryType, $column, $scope);
        $valueType = $this->queryAttributeTypeResolver->resolveValueType(
            $attributeType,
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
}
