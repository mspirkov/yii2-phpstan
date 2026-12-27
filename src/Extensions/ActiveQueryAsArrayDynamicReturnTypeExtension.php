<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryRowTypeResolver;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ArrayType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\MixedType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use yii\db\ActiveQuery;

/**
 * Resolves the rows that the methods running an `ActiveQuery` return after `asArray()` to array shapes. The shape isn't
 * a part of the type of the query itself, since a later call, e.g. of `select()`, changes the rows.
 *
 * @internal
 */
final class ActiveQueryAsArrayDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private const METHOD_ALL = 'all';
    private const METHOD_BATCH = 'batch';
    private const METHOD_EACH = 'each';
    private const METHOD_ONE = 'one';

    /** @var list<string> the methods that take the size of a batch before the DB connection */
    private const BATCH_METHODS = [self::METHOD_BATCH, self::METHOD_EACH];

    /** @var list<string> */
    private const METHODS = [self::METHOD_ALL, self::METHOD_BATCH, self::METHOD_EACH, self::METHOD_ONE];

    /** @var list<string> the methods through which the supported methods run the query and build the rows */
    private const QUERY_METHODS = ['createCommand', 'createModels', 'populate'];

    private const DB_ARG_POSITION = 0;
    private const BATCH_DB_ARG_POSITION = 1;

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private DbConnectionAnalyzer $dbConnectionAnalyzer;

    private QueryAnalyzer $queryAnalyzer;

    private QueryRowTypeResolver $queryRowTypeResolver;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        DbConnectionAnalyzer $dbConnectionAnalyzer,
        QueryAnalyzer $queryAnalyzer,
        QueryRowTypeResolver $queryRowTypeResolver
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->dbConnectionAnalyzer = $dbConnectionAnalyzer;
        $this->queryAnalyzer = $queryAnalyzer;
        $this->queryRowTypeResolver = $queryRowTypeResolver;
    }

    public function getClass(): string
    {
        return ActiveQuery::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        if (!in_array($methodReflection->getName(), self::METHODS, true)) {
            return false;
        }

        // A query class that overrides the method, or declares its type in a `@method` tag, keeps its own type
        return $methodReflection->getDeclaringClass()->getName() === ActiveQuery::class;
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope
    ): ?Type {
        if (!$this->queryAnalyzer->isAsArray($methodCall->var, $scope)) {
            return null;
        }

        $methodName = $methodReflection->getName();
        $areIntegersNative = $this->dbConnectionAnalyzer->areIntegersNative(
            $methodCall,
            in_array($methodName, self::BATCH_METHODS, true) ? self::BATCH_DB_ARG_POSITION : self::DB_ARG_POSITION,
            self::QUERY_METHODS,
            $scope,
            $scope->getType($this->queryAnalyzer->getChainRoot($methodCall->var))
        );

        if ($areIntegersNative === null) {
            return null;
        }

        $rowType = $this->queryRowTypeResolver->resolve($methodCall->var, $areIntegersNative, $scope);
        if ($rowType === null) {
            $modelType = $this->activeRecordRelationAnalyzer->getQueryModelType($scope->getType($methodCall->var));
            if ($modelType->isArray()->yes()) {
                return null;
            }

            // The type of a query class that isn't generic still names the model after `asArray()`
            $rowType = new ArrayType(new StringType(), new MixedType());
        }

        return (new GenericObjectType(ActiveQuery::class, [$rowType]))
            ->getMethod($methodName, $scope)
            ->getOnlyVariant()
            ->getReturnType();
    }
}
