<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Type;

/**
 * Analyzes the calls in the chain that builds an `ActiveQuery`, taking into account the methods that its class overrides,
 * even when the types in the chain don't name this class. `isOwn` of a call tells that it runs a plain method of the user's
 * query class rather than one of Yii.
 *
 * @internal
 *
 * @phpstan-import-type PlainQuery from QueryMethodAnalyzer
 *
 * @phpstan-type QueryCall array{node: MethodCall, name: string, isOwn: bool, canBeIndexed: bool}
 */
final class QueryCallAnalyzer
{
    /** @var list<string> the methods that run a query and build its rows */
    private const RUN_METHODS = [
        'all',
        'average',
        'batch',
        'column',
        'count',
        'createCommand',
        'createModels',
        'each',
        'max',
        'min',
        'one',
        'populate',
        'prepare',
        'queryScalar',
        'scalar',
        'sum',
    ];

    private QueryClassMethodAnalyzer $queryClassMethodAnalyzer;

    public function __construct(QueryClassMethodAnalyzer $queryClassMethodAnalyzer)
    {
        $this->queryClassMethodAnalyzer = $queryClassMethodAnalyzer;
    }

    /**
     * Returns the calls at the end of the chain that builds the query, the last one first, up to the expression that
     * they start from. The calls end at a method that may return another query or change the rows without Yii's own
     * methods in the chain telling it.
     *
     * @return array{start: Expr, calls: list<QueryCall>}
     */
    public function findCalls(Expr $query, Scope $scope): array
    {
        $calls = [];
        $lastClassNames = $scope->getType($query)->getObjectClassNames();
        while ($query instanceof MethodCall && $query->name instanceof Identifier) {
            $queryType = $scope->getType($query->var);
            $methodName = $query->name->toLowerString();
            $call = ['node' => $query, 'name' => $methodName, 'isOwn' => false, 'canBeIndexed' => false];
            if ($this->queryClassMethodAnalyzer->isYiiMethod($queryType, $methodName, $scope)) {
                $yiiCalls = $this->applyQueryType([$call], $queryType, $scope);
                if ($yiiCalls === null) {
                    break;
                }

                $calls = array_merge($calls, $yiiCalls);
                $query = $query->var;

                continue;
            }

            // The method may declare a less specific type than the class of the query, e.g. `ActiveQuery`, which hides
            // the methods that the class overrides from the calls after it
            $isClassHidden = $queryType->getObjectClassNames() !== $lastClassNames;
            if ($isClassHidden && !$this->queryClassMethodAnalyzer->areYiiMethods($queryType, self::RUN_METHODS, $scope)) {
                break;
            }

            $ownCalls = $this->applyQueryType(array_merge($calls, [$call]), $queryType, $scope);
            if ($ownCalls === null) {
                break;
            }

            $calls = $ownCalls;
            $query = $query->var;
        }

        return ['start' => $query, 'calls' => $calls];
    }

    /**
     * Resolves the calls for the classes that the query may be of and the declared type doesn't name, like
     * `canHideOverrides()`. Returns `null` when such a class overrides a method that runs the query, or one of the
     * called methods in a way that may change the rows.
     *
     * @param list<QueryCall> $calls
     * @param PlainQuery $query
     *
     * @return list<QueryCall>|null
     */
    public function applyHiddenOverrides(array $calls, array $query, Type $declaredType, Scope $scope): ?array
    {
        foreach ($this->findHiddenTypes($query, $declaredType) as $queryType) {
            if (!$this->queryClassMethodAnalyzer->areYiiMethods($queryType, self::RUN_METHODS, $scope)) {
                return null;
            }

            $calls = $this->applyQueryType($calls, $queryType, $scope);
            if ($calls === null) {
                return null;
            }
        }

        return $calls;
    }

    /**
     * Whether the query may be of a class that the declared type doesn't name, e.g. a `PostQuery` returned as an
     * `ActiveQuery<Post>`, and that overrides one of the methods called on the query or one that runs it.
     *
     * @param PlainQuery $query
     * @param list<string> $methodNames
     */
    public function canHideOverrides(array $query, Type $declaredType, array $methodNames, Scope $scope): bool
    {
        foreach ($this->findHiddenTypes($query, $declaredType) as $queryType) {
            if (!$this->queryClassMethodAnalyzer->areYiiMethods($queryType, array_merge(self::RUN_METHODS, $methodNames), $scope)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the types of the query other than the declared one.
     *
     * @param PlainQuery $query
     *
     * @return list<Type>
     */
    private function findHiddenTypes(array $query, Type $declaredType): array
    {
        $declaredClassNames = $declaredType->getObjectClassNames();

        return array_values(array_filter(
            $query['queryTypes'],
            static fn(Type $queryType): bool => $queryType->getObjectClassNames() !== $declaredClassNames
        ));
    }

    /**
     * Resolves the calls for a query of the type, or returns `null` when one of them may change the rows without Yii's
     * own methods in the chain telling it.
     *
     * @param list<QueryCall> $calls
     *
     * @return list<QueryCall>|null
     */
    private function applyQueryType(array $calls, Type $queryType, Scope $scope): ?array
    {
        $resolvedCalls = [];
        foreach ($calls as $call) {
            $method = $this->queryClassMethodAnalyzer->resolveMethod($queryType, $call['name'], $scope);
            if ($method === null) {
                return null;
            }

            $call['isOwn'] = $call['isOwn'] || !$this->queryClassMethodAnalyzer->isYiiMethod($queryType, $call['name'], $scope);
            $call['canBeIndexed'] = $call['canBeIndexed'] || $method['canBeIndexed'];
            $resolvedCalls[] = $call;
        }

        return $resolvedCalls;
    }
}
