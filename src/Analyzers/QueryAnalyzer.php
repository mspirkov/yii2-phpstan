<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use yii\BaseYii;
use yii\db\ActiveQuery;
use yii\db\ActiveQueryInterface;
use yii\db\ActiveRecord;
use yii\db\Query;
use yii\db\QueryInterface;

/**
 * Detects expressions that can hold a DB query, an instance of `yii\db\QueryInterface`, and analyzes the chain of calls
 * that builds an `ActiveQuery`.
 *
 * @internal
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
    private const METHOD_CREATE_OBJECT = 'createobject';
    private const METHOD_EMULATE_EXECUTION = 'emulateexecution';
    private const METHOD_FIND = 'find';
    private const METHOD_GROUP_BY = 'groupby';
    private const METHOD_JOIN_WITH = 'joinwith';

    /** The groupings that add a row with the totals, also when the table has no rows */
    private const TOTALS_PATTERN = '/\b(?:cube|grouping\s+sets|rollup)\b/i';

    private const JOIN_WITH_TYPE_ARG_POSITION = 2;
    private const PARAMETER_JOIN_TYPE = 'joinType';

    /** @var list<string> the lowercase names of the methods that can add rows without a row of the model's own table */
    private const FOREIGN_ROW_METHODS = ['from', 'join', 'rightjoin', 'union', 'withquery'];

    /** @var list<string> the lowercase names of the methods that change the rows of a query or how it returns them */
    private const ROW_METHODS = [
        'addselect',
        self::METHOD_AS_ARRAY,
        self::METHOD_EMULATE_EXECUTION,
        'from',
        'innerjoinwith',
        'inverseof',
        'join',
        self::METHOD_JOIN_WITH,
        'rightjoin',
        'select',
        'union',
        'with',
        'withquery',
    ];

    /** @var list<string> the methods in which a query class may set up every query it creates */
    private const INITIALIZATION_METHODS = ['__construct', 'init'];

    private ClassNodeFinder $classNodeFinder;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    public function __construct(
        ClassNodeFinder $classNodeFinder,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver
    ) {
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
    }

    public function isQueryExpression(Expr $expr, Scope $scope): bool
    {
        return $this->expressionTypeAnalyzer->isTypeAnyOf($scope->getType($expr), self::QUERY_CLASSES);
    }

    /**
     * Whether `ActiveQuery` or `Query` itself declares the method of the query, rather than a query class of the user.
     */
    public function isYiiMethod(Type $queryType, string $methodName, Scope $scope): bool
    {
        $queryClass = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType($queryType, ActiveQuery::class);
        if ($queryClass === null || !$queryClass->hasMethod($methodName)) {
            return false;
        }

        $declaringClass = $queryClass->getMethod($methodName, $scope)->getDeclaringClass();

        return in_array($declaringClass->getName(), [ActiveQuery::class, Query::class], true);
    }

    /**
     * @param list<string> $methodNames
     */
    public function areYiiMethods(Type $queryType, array $methodNames, Scope $scope): bool
    {
        foreach ($methodNames as $methodName) {
            if (!$this->isYiiMethod($queryType, $methodName, $scope)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether one of Yii's own methods changes the columns or the relations in the rows of a query, or how it returns
     * them.
     *
     * @param list<string> $methodNames in lowercase
     */
    public function canChangeRows(array $methodNames): bool
    {
        return array_intersect(self::ROW_METHODS, $methodNames) !== [];
    }

    /**
     * Whether `find()` of the model returns a query with the rows of its table as they are: the method of Yii itself, or
     * one that only creates a query or takes that of the parent class, with calls like `andWhere()`.
     */
    public function hasPlainFind(ClassReflection $modelClass, Scope $scope): bool
    {
        $findMethod = $modelClass->getNativeMethod(self::METHOD_FIND);
        $declaringClass = $findMethod->getDeclaringClass();
        if ($declaringClass->getName() === ActiveRecord::class) {
            return true;
        }

        $expr = $this->classNodeFinder->findSingleReturnExpression($declaringClass, self::METHOD_FIND);

        $methodNames = [];
        while ($expr instanceof MethodCall && $expr->name instanceof Identifier) {
            $methodNames[] = $expr->name->toLowerString();
            $expr = $expr->var;
        }

        $queryType = $findMethod->getOnlyVariant()->getReturnType();
        if ($this->canChangeRows($methodNames) || !$this->areYiiMethods($queryType, $methodNames, $scope)) {
            return false;
        }

        $parentClass = $declaringClass->getParentClass();
        if ($parentClass !== null && $this->isParentFindCall($expr)) {
            return $this->hasPlainFind($parentClass, $scope);
        }

        $queryClassName = $this->resolveCreatedClassName($expr, $declaringClass);
        $queryClass = $queryClassName === null ? null : (new ObjectType($queryClassName))->getClassReflection();
        if ($queryClass === null) {
            return false;
        }

        return $this->expressionTypeAnalyzer->hasMethodsOf(
            $queryClass,
            ActiveQuery::class,
            self::INITIALIZATION_METHODS
        );
    }

    /**
     * Whether the query may be for a subclass of the model that the chain of calls names. `static`, `self` and `parent`
     * all pass on the class that the method is called on, and `find()` creates the query for it.
     */
    public function canFindSubclass(Expr $query, Scope $scope): bool
    {
        $root = $this->getChainRoot($query);
        if (!$root instanceof StaticCall || !$root->class instanceof Name || !$root->class->isSpecialClassName()) {
            return false;
        }

        $classReflection = $scope->getClassReflection();

        return $classReflection === null
            || $root->class->toLowerString() === 'parent'
            || !$classReflection->isFinalByKeyword();
    }

    /**
     * Whether the chain of calls that builds the query surely ends up with `asArray()` on. A method of the user's query
     * class may turn it off, so only Yii's own methods may follow the call.
     */
    public function isAsArray(Expr $query, Scope $scope): bool
    {
        while ($query instanceof MethodCall && $query->name instanceof Identifier) {
            $methodName = $query->name->toLowerString();
            if (!$this->isYiiMethod($scope->getType($query->var), $methodName, $scope)) {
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
     * Returns the expression that the chain of calls starts with, e.g. `Post::find()`.
     */
    public function getChainRoot(Expr $query): Expr
    {
        while ($query instanceof MethodCall) {
            $query = $query->var;
        }

        return $query;
    }

    /**
     * Whether `emulateExecution()` may be on for the query. It's off by default, so only a chain of Yii's own methods
     * on `find()` of a model that doesn't call it tells that it's off.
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
     * Returns the calls that follow `find()` of a model in the chain by their lowercase names, or `null` when the chain
     * starts with anything else, or when `find()` itself or a method of the user's query class may set up the query in
     * any way. The last call of a method comes first.
     *
     * @return array<string, non-empty-list<MethodCall>>|null
     */
    public function findCallsAfterFind(Expr $query, Scope $scope): ?array
    {
        $calls = [];
        while ($query instanceof MethodCall && $query->name instanceof Identifier) {
            $methodName = $query->name->toLowerString();
            if (!$this->isYiiMethod($scope->getType($query->var), $methodName, $scope)) {
                return null;
            }

            $calls[$methodName][] = $query;
            $query = $query->var;
        }

        $modelClass = $this->resolveFindClass($query, $scope);

        return $modelClass !== null && $this->hasPlainFind($modelClass, $scope) ? $calls : null;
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

    private function isParentFindCall(?Expr $expr): bool
    {
        if (!$expr instanceof StaticCall || !$expr->class instanceof Name || !$expr->name instanceof Identifier) {
            return false;
        }

        return $expr->class->toLowerString() === 'parent' && $expr->name->toLowerString() === self::METHOD_FIND;
    }

    /**
     * Returns the class that `new PostQuery(static::class)` or `Yii::createObject(PostQuery::class, [static::class])`
     * creates, or `null` for any other expression, also with a config, which may set up the query.
     */
    private function resolveCreatedClassName(?Expr $expr, ClassReflection $declaringClass): ?string
    {
        if ($expr instanceof New_ && $expr->class instanceof Name) {
            return count($expr->args) === 1 ? $expr->class->toString() : null;
        }

        if (!$expr instanceof StaticCall || !$expr->class instanceof Name || !$expr->name instanceof Identifier) {
            return null;
        }

        $isYii = $this->expressionTypeAnalyzer->isClassNameOf($expr->class->toString(), BaseYii::class);
        if (!$isYii || $expr->name->toLowerString() !== self::METHOD_CREATE_OBJECT) {
            return null;
        }

        $classArg = $expr->args[0] ?? null;
        $paramsArg = $expr->args[1] ?? null;
        if (!$classArg instanceof Arg || !$paramsArg instanceof Arg) {
            return null;
        }

        if (!$paramsArg->value instanceof Array_ || count($paramsArg->value->items) !== 1) {
            return null;
        }

        return $this->expressionValueResolver->getSingleInitializerStringValue(
            $classArg->value,
            InitializerExprContext::fromClassReflection($declaringClass)
        );
    }
}
