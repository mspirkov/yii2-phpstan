<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\DbConnectionComponentResolver;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\TrinaryLogic;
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
    /** @var list<string> the methods through which `count()` runs the query */
    private const QUERY_METHODS = ['createCommand', 'queryScalar'];

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private DbConnectionAnalyzer $dbConnectionAnalyzer;

    private DbConnectionComponentResolver $dbConnectionComponentResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        DbConnectionAnalyzer $dbConnectionAnalyzer,
        DbConnectionComponentResolver $dbConnectionComponentResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->dbConnectionAnalyzer = $dbConnectionAnalyzer;
        $this->dbConnectionComponentResolver = $dbConnectionComponentResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    public function getClass(): string
    {
        return ActiveQuery::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        // A query class that overrides the method, or declares its type in a `@method` tag, keeps its own type
        return $methodReflection->getName() === 'count'
            && $methodReflection->getDeclaringClass()->getName() === Query::class;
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

        $areIntegersNative = $this->areIntegersNative($methodCall, $queryType, $scope);

        $types = [];
        if (!$areIntegersNative->no()) {
            $types[] = IntegerRangeType::fromInterval(0, null);
        }

        if (!$areIntegersNative->yes()) {
            $types[] = TypeCombinator::intersect(new StringType(), new AccessoryNumericStringType());

            // `emulateExecution()` makes the count an integer `0` on any connection
            $types[] = new ConstantIntegerType(0);
        }

        return TypeCombinator::union(...$types);
    }

    private function areIntegersNative(MethodCall $methodCall, Type $queryType, Scope $scope): TrinaryLogic
    {
        $results = [];
        foreach ($this->resolveConnectionIds($methodCall, $queryType, $scope) as $id) {
            $results[] = $id === null
                ? TrinaryLogic::createMaybe()
                : $this->dbConnectionAnalyzer->areIntegersNative($id, $scope);
        }

        return $results === [] ? TrinaryLogic::createMaybe() : TrinaryLogic::extremeIdentity(...$results);
    }

    /**
     * Returns the component IDs of the connections the query may use, with `null` for an unknown one.
     *
     * @return list<string|null>
     */
    private function resolveConnectionIds(MethodCall $methodCall, Type $queryType, Scope $scope): array
    {
        $args = $methodCall->getArgs();
        foreach ($args as $arg) {
            // The unpacked arguments may include the connection
            if ($arg->unpack) {
                return [];
            }
        }

        if (isset($args[1]) && !$scope->getType($args[1]->value)->isNull()->yes()) {
            return [$this->dbConnectionComponentResolver->resolveExpression($args[1]->value, $scope)];
        }

        $ids = [];
        $modelType = $this->activeRecordRelationAnalyzer->getQueryModelType($queryType);
        foreach ($modelType->getObjectClassReflections() as $modelClass) {
            $ids[] = $this->dbConnectionComponentResolver->resolveModel($modelClass);
        }

        return $ids;
    }
}
