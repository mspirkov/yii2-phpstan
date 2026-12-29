<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use yii\db\ActiveQueryInterface;
use yii\db\ActiveRecord;
use yii\db\QueryInterface;

/**
 * Detects expressions that can hold a DB query, an instance of `yii\db\QueryInterface`, and analyzes the chain of calls
 * that builds an `ActiveQuery`.
 *
 * @internal
 *
 * @phpstan-import-type PlainQuery from QueryMethodAnalyzer
 * @phpstan-import-type QueryCall from QueryCallAnalyzer
 */
final class QueryAnalyzer
{
    /** @var list<class-string> */
    private const QUERY_CLASSES = [
        ActiveQueryInterface::class,
        QueryInterface::class,
    ];

    private const METHOD_ADD_GROUP_BY = 'addgroupby';
    private const METHOD_AS_ARRAY = 'asarray';
    private const METHOD_EMULATE_EXECUTION = 'emulateexecution';
    private const METHOD_FIND = 'find';
    private const METHOD_GROUP_BY = 'groupby';
    private const METHOD_INDEX_BY = 'indexby';
    private const METHOD_JOIN_WITH = 'joinwith';

    private const JOIN_WITH_TYPE_ARG_POSITION = 2;
    private const PARAMETER_JOIN_TYPE = 'joinType';

    /** @var list<string> the lowercase names of the methods that can add rows without a row of the model's own table */
    private const FOREIGN_ROW_METHODS = ['from', 'join', 'rightjoin', 'union', 'withquery'];

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private QueryCallAnalyzer $queryCallAnalyzer;

    private QueryClassMethodAnalyzer $queryClassMethodAnalyzer;

    private QueryMethodAnalyzer $queryMethodAnalyzer;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        QueryCallAnalyzer $queryCallAnalyzer,
        QueryClassMethodAnalyzer $queryClassMethodAnalyzer,
        QueryMethodAnalyzer $queryMethodAnalyzer
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->queryCallAnalyzer = $queryCallAnalyzer;
        $this->queryClassMethodAnalyzer = $queryClassMethodAnalyzer;
        $this->queryMethodAnalyzer = $queryMethodAnalyzer;
    }

    public function isQueryExpression(Expr $expr, Scope $scope): bool
    {
        return $this->expressionTypeAnalyzer->isTypeAnyOf($scope->getType($expr), self::QUERY_CLASSES);
    }

    /**
     * Whether the query may be for a subclass of the model that the chain of calls names. `static`, `self` and `parent`
     * all pass on the class that the method is called on, and `find()` creates the query for it. So may a method that
     * is called on an object of the model.
     */
    public function canFindSubclass(Expr $query, Scope $scope): bool
    {
        $root = $this->getChainRoot($query, $scope);
        if ($root instanceof StaticCall && $root->class instanceof Name && $root->class->isSpecialClassName()) {
            $calledClass = $scope->getClassReflection();
            $canBeSubclass = $this->expressionValueResolver->isParentKeyword($root->class);
        } elseif ($root instanceof MethodCall || ($root instanceof StaticCall && $root->class instanceof Expr)) {
            $calledClass = $this->resolveCalledClass($root, $scope);
            $canBeSubclass = false;
        } else {
            return false;
        }

        if ($calledClass === null || (!$canBeSubclass && $calledClass->isFinalByKeyword())) {
            return false;
        }

        // The method of a repository or another model names the model in its type
        $modelClass = $this->activeRecordRelationAnalyzer->resolveQueryModelClass($scope->getType($root));

        return $this->expressionTypeAnalyzer->isClassReflectionOf(
            $calledClass,
            $modelClass === null ? ActiveRecord::class : $modelClass->getName()
        );
    }

    /**
     * Whether the chain of calls that builds the query surely ends up with `asArray()` on. A method of the user's query
     * class may turn it off, so only Yii's own methods and those whose body tells that they don't may follow the call.
     */
    public function isAsArray(Expr $query, Scope $scope): bool
    {
        foreach ($this->queryCallAnalyzer->findCalls($query, $scope)['calls'] as $call) {
            // A plain `asArray()` of the query class doesn't call the one of Yii, so it changes nothing
            if ($call['name'] === self::METHOD_AS_ARRAY && !$call['isOwn']) {
                $arg = $call['node']->getArgs()[0] ?? null;

                return $arg === null || (!$arg->unpack && $scope->getType($arg->value)->isTrue()->yes());
            }
        }

        return false;
    }

    /**
     * Returns the expression that creates the query of the chain of calls, e.g. `Post::find()` or `$this->find()` of a
     * repository.
     */
    public function getChainRoot(Expr $query, Scope $scope): Expr
    {
        while ($query instanceof MethodCall && $this->isQueryExpression($query->var, $scope)) {
            $query = $query->var;
        }

        return $query;
    }

    /**
     * Whether `emulateExecution()` may be on for the query. It's off by default, so only a chain of known calls on
     * `find()` of a model, or on a method that returns such a query, that doesn't call it tells that it's off.
     */
    public function canEmulateExecution(Expr $query, Scope $scope): bool
    {
        $calls = $this->findCallsAfterFind($query, $scope);

        return $calls === null || array_key_exists(self::METHOD_EMULATE_EXECUTION, $calls);
    }

    /**
     * Whether a row of the query may lack the columns of the model or take them from elsewhere, e.g. after a right
     * join, so that even a column that is never `NULL` in the table may be `NULL`.
     */
    public function canHaveForeignRows(Expr $query, Scope $scope): bool
    {
        $calls = $this->findCallsAfterFind($query, $scope);
        if ($calls === null || array_intersect(self::FOREIGN_ROW_METHODS, array_keys($calls)) !== []) {
            return true;
        }

        foreach ($calls[self::METHOD_JOIN_WITH] ?? [] as $call) {
            if (!$this->isLeftJoinWith($call)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the query surely has a `GROUP BY`, so that each of its rows stands for at least one row of the table. The
     * calls inside a method of the user's query class don't count: they may be under a condition, but never undo others.
     */
    public function isGrouped(Expr $query, Scope $scope): bool
    {
        $calls = $this->findCallsAfterFind($query, $scope) ?? [];

        // `groupBy()` replaces the columns, and `addGroupBy()` adds more of them
        $groupCalls = array_merge(
            array_slice($calls[self::METHOD_GROUP_BY] ?? [], 0, 1),
            $calls[self::METHOD_ADD_GROUP_BY] ?? []
        );

        foreach ($groupCalls as $call) {
            if (!$this->hasPlainGroups($call, $scope)) {
                return false;
            }
        }

        return $groupCalls !== [];
    }

    /**
     * Returns the type of what the query indexes its rows by, the argument of `indexBy()`: `null` as a type when the
     * query surely doesn't index them, and `null` itself when that's unknown.
     */
    public function findIndexType(Expr $query, Scope $scope): ?Type
    {
        $chain = $this->resolveChain($query, $scope);
        if ($chain === null) {
            return null;
        }

        // The last call of `indexBy()` counts, also inside a method of the query class, where its argument is unknown
        foreach ($chain['calls'] as $call) {
            if ($call['canBeIndexed']) {
                return null;
            }

            if ($call['name'] === self::METHOD_INDEX_BY && !$call['isOwn']) {
                $arg = $call['node']->getArgs()[0] ?? null;

                return $arg === null || $arg->unpack ? null : $scope->getType($arg->value);
            }
        }

        // The method at the start of the chain may index the rows itself
        return $chain['rootQuery']['canBeIndexed'] ? null : new NullType();
    }

    /**
     * Returns the calls of Yii's own methods that follow `find()` of a model, or a method that returns such a query, in
     * the chain by their lowercase names. The last call of a method comes first. The methods of the user's query class
     * that leave the rows as they are, e.g. `active()`, are left out.
     *
     * Returns `null` when the chain starts with anything else, or when that method itself or one of the query class may
     * set up the query in any way.
     *
     * @return array<string, non-empty-list<MethodCall>>|null
     */
    public function findCallsAfterFind(Expr $query, Scope $scope): ?array
    {
        $chain = $this->resolveChain($query, $scope);
        if ($chain === null) {
            return null;
        }

        $calls = [];
        foreach ($chain['calls'] as $call) {
            if (!$call['isOwn']) {
                $calls[$call['name']][] = $call['node'];
            }
        }

        return $calls;
    }

    /**
     * Returns all the calls after the start of the chain, the last one first, and the query that the start gives, or
     * `null` when either isn't known to leave the rows as they are.
     *
     * @return array{calls: list<QueryCall>, rootQuery: PlainQuery}|null
     */
    private function resolveChain(Expr $query, Scope $scope): ?array
    {
        if ($this->queryClassMethodAnalyzer->hasOwnPreparation($scope->getType($query), $scope)) {
            return null;
        }

        $root = $this->getChainRoot($query, $scope);
        $chain = $this->queryCallAnalyzer->findCalls($query, $scope);
        if ($chain['start'] !== $root) {
            return null;
        }

        $rootQuery = $this->resolveRootQuery($root, $scope);
        if ($rootQuery === null) {
            return null;
        }

        $calls = $this->queryCallAnalyzer->applyHiddenOverrides(
            $chain['calls'],
            $rootQuery,
            $scope->getType($root),
            $scope
        );

        return $calls === null ? null : ['calls' => $calls, 'rootQuery' => $rootQuery];
    }

    /**
     * Whether the call surely groups by at least one column or expression, and without rows for the totals.
     */
    private function hasPlainGroups(MethodCall $call, Scope $scope): bool
    {
        $arg = $call->getArgs()[0] ?? null;
        if ($arg === null || $arg->unpack) {
            return false;
        }

        $columnsType = $scope->getType($arg->value);
        if ($columnsType->isIterableAtLeastOnce()->yes()) {
            $columnsType = $columnsType->getIterableValueType();
        }

        // An `Expression` or an unknown string may contain anything, e.g. `WITH ROLLUP`
        $columns = $columnsType->getConstantStrings();
        if ($columns === [] || !$columnsType->isString()->yes()) {
            return false;
        }

        foreach ($columns as $column) {
            if (!$this->queryClassMethodAnalyzer->isPlainGroup($column->getValue())) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the `joinWith()` call leaves out the join type, a left join by default.
     */
    private function isLeftJoinWith(MethodCall $call): bool
    {
        $args = $call->getArgs();
        foreach ($args as $arg) {
            // The unpacked arguments may include the join type
            if ($arg->unpack) {
                return false;
            }

            if ($arg->name !== null && $arg->name->toString() === self::PARAMETER_JOIN_TYPE) {
                return false;
            }
        }

        return count($args) <= self::JOIN_WITH_TYPE_ARG_POSITION;
    }

    /**
     * Returns the query that the expression at the start of a chain gives, `find()` of a model or a method that returns
     * such a query, or `null` when it's anything else or may set up the rows of the query.
     *
     * @return PlainQuery|null
     */
    private function resolveRootQuery(Expr $root, Scope $scope): ?array
    {
        $modelClass = $this->resolveFindClass($root, $scope);

        return $modelClass === null
            ? $this->resolveMethodQuery($root, $scope)
            : $this->queryMethodAnalyzer->resolveFind($modelClass, $scope);
    }

    /**
     * Returns the class of the model that the expression calls `find()` of, or `null` when it isn't such a call.
     */
    private function resolveFindClass(Expr $expr, Scope $scope): ?ClassReflection
    {
        if (!$expr instanceof StaticCall || !$expr->class instanceof Name || !$expr->name instanceof Identifier) {
            return null;
        }

        if ($expr->name->toLowerString() !== self::METHOD_FIND) {
            return null;
        }

        $className = $scope->resolveName($expr->class);
        if (!$this->expressionTypeAnalyzer->isClassNameOf($className, ActiveRecord::class)) {
            return null;
        }

        return (new ObjectType($className))->getClassReflection();
    }

    /**
     * Returns the query that a method of any class, e.g. `$this->find()` of a repository, creates, or `null`
     * when the expression isn't such a call or the body of the method doesn't tell that it leaves the rows as they are.
     *
     * @return PlainQuery|null
     */
    private function resolveMethodQuery(Expr $expr, Scope $scope): ?array
    {
        if (!$expr instanceof MethodCall && !$expr instanceof StaticCall) {
            return null;
        }

        $classReflection = $this->resolveCalledClass($expr, $scope);
        $modelClass = $this->activeRecordRelationAnalyzer->resolveQueryModelClass($scope->getType($expr));
        if ($classReflection === null || $modelClass === null || !$expr->name instanceof Identifier) {
            return null;
        }

        if ($this->queryMethodAnalyzer->resolveFind($modelClass, $scope) === null) {
            return null;
        }

        return $this->queryMethodAnalyzer->resolveQuery(
            $classReflection,
            $expr->name->toString(),
            $modelClass,
            $scope
        );
    }

    /**
     * Returns the class that the method is called on, or `null` when it isn't a single known class.
     *
     * @param MethodCall|StaticCall $call
     */
    private function resolveCalledClass(Expr $call, Scope $scope): ?ClassReflection
    {
        if ($call instanceof MethodCall) {
            $objectType = $scope->getType($call->var);
        } else {
            $objectType = $call->class instanceof Name
                ? $scope->resolveTypeByName($call->class)
                : $scope->getType($call->class);
        }

        $classReflections = $objectType->getObjectClassReflections();

        return count($classReflections) === 1 ? $classReflections[0] : null;
    }
}
