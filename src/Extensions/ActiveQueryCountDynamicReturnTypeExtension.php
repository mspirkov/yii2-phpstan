<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\DbConnectionComponentResolver;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\IntegerRangeType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Resolves `ActiveQuery::count()` to the type in which the connection of the query returns integers, or to both an
 * integer and a numeric string when the connection is unknown.
 *
 * @internal
 */
final class ActiveQueryCountDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private const METHOD_COUNT = 'count';

    /** @var list<string> the methods through which `count()` runs the query */
    private const QUERY_METHODS = ['createCommand', 'queryScalar'];

    private const DB_ARG_POSITION = 1;

    private DbConnectionAnalyzer $dbConnectionAnalyzer;

    private DbConnectionComponentResolver $dbConnectionComponentResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private QueryAnalyzer $queryAnalyzer;

    public function __construct(
        DbConnectionAnalyzer $dbConnectionAnalyzer,
        DbConnectionComponentResolver $dbConnectionComponentResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        QueryAnalyzer $queryAnalyzer
    ) {
        $this->dbConnectionAnalyzer = $dbConnectionAnalyzer;
        $this->dbConnectionComponentResolver = $dbConnectionComponentResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->queryAnalyzer = $queryAnalyzer;
    }

    public function getClass(): string
    {
        return ActiveQuery::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        if ($methodReflection->getName() !== self::METHOD_COUNT) {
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

        $areIntegersNative = $this->dbConnectionAnalyzer->areIntegersNative($connectionIds, $scope);

        $types = [];
        if (!$areIntegersNative->no()) {
            $types[] = IntegerRangeType::fromInterval(0, null);
        }

        if (!$areIntegersNative->yes()) {
            $types[] = TypeCombinator::intersect(new StringType(), new AccessoryNumericStringType());
        }

        // `emulateExecution()` makes the count an integer `0` on any connection
        if ($this->queryAnalyzer->canEmulateExecution($methodCall->var, $scope)) {
            $types[] = new ConstantIntegerType(0);
        }

        return TypeCombinator::union(...$types);
    }
}
