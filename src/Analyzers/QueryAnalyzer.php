<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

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

    /** The groupings that add a row with the totals, also when the table has no rows */
    private const TOTALS_PATTERN = '/\b(?:cube|grouping\s+sets|rollup)\b/i';

    private const JOIN_WITH_TYPE_ARG_POSITION = 2;
    private const PARAMETER_JOIN_TYPE = 'joinType';

    /** @var list<string> the lowercase names of the methods that can add rows without a row of the model's own table */
    private const FOREIGN_ROW_METHODS = ['from', 'join', 'rightjoin', 'union', 'withquery'];

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private QueryMethodAnalyzer $queryMethodAnalyzer;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        QueryMethodAnalyzer $queryMethodAnalyzer
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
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
            $canBeSubclass = $root->class->toLowerString() === 'parent';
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
     * class may turn it off, so only Yii's own methods may follow the call.
     */
    public function isAsArray(Expr $query, Scope $scope): bool
    {
        while ($query instanceof MethodCall && $query->name instanceof Identifier) {
            $methodName = $query->name->toLowerString();
            if (!$this->queryMethodAnalyzer->isYiiMethod($scope->getType($query->var), $methodName, $scope)) {
                return false;
            }

            if ($methodName === self::METHOD_AS_ARRAY) {
                $arg = $query->getArgs()[0] ?? null;

                return $arg === null || (!$arg->unpack && $scope->getType($arg->value)->isTrue()->yes());
            }

            $query = $query->var;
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
     * Whether `emulateExecution()` may be on for the query. It's off by default, so only a chain of Yii's own methods
     * on `find()` of a model, or on a method that returns such a query, that doesn't call it tells that it's off.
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
     * Whether the query surely has a `GROUP BY`, so that each of its rows stands for at least one row of the table.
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
        $calls = $this->findCallsAfterFind($query, $scope);
        if ($calls === null) {
            return null;
        }

        $indexCall = $calls[self::METHOD_INDEX_BY][0] ?? null;
        if ($indexCall !== null) {
            $arg = $indexCall->getArgs()[0] ?? null;

            return $arg === null || $arg->unpack ? null : $scope->getType($arg->value);
        }

        // The method at the start of the chain may index the rows itself
        $rootQuery = $this->resolveRootQuery($this->getChainRoot($query, $scope), $scope);

        return $rootQuery === null || $rootQuery['canBeIndexed'] ? null : new NullType();
    }

    /**
     * Returns the calls that follow `find()` of a model, or a method that returns such a query, in the chain by their
     * lowercase names, or `null` when the chain starts with anything else, or when that method itself or one of the
     * user's query class may set up the query in any way. The last call of a method comes first.
     *
     * @return array<string, non-empty-list<MethodCall>>|null
     */
    public function findCallsAfterFind(Expr $query, Scope $scope): ?array
    {
        $calls = [];
        $root = $this->getChainRoot($query, $scope);
        while ($query !== $root && $query instanceof MethodCall && $query->name instanceof Identifier) {
            $methodName = $query->name->toLowerString();
            if (!$this->queryMethodAnalyzer->isYiiMethod($scope->getType($query->var), $methodName, $scope)) {
                return null;
            }

            $calls[$methodName][] = $query;
            $query = $query->var;
        }

        $rootQuery = $this->resolveRootQuery($query, $scope);
        if ($rootQuery === null) {
            return null;
        }

        $methodNames = array_keys($calls);

        return $this->queryMethodAnalyzer->canHideOverrides($rootQuery, $scope->getType($query), $methodNames, $scope)
            ? null
            : $calls;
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
            if (trim($column->getValue()) === '' || preg_match(self::TOTALS_PATTERN, $column->getValue()) === 1) {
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
