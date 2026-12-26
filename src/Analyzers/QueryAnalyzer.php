<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Type;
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

    private const METHOD_AS_ARRAY = 'asarray';
    private const METHOD_EMULATE_EXECUTION = 'emulateexecution';
    private const METHOD_FIND = 'find';
    private const METHOD_JOIN_WITH = 'joinwith';

    private const JOIN_WITH_TYPE_ARG_POSITION = 2;
    private const PARAMETER_JOIN_TYPE = 'joinType';

    /** @var list<string> the lowercase names of the methods that can add rows without a row of the model's own table */
    private const FOREIGN_ROW_METHODS = ['from', 'join', 'rightjoin', 'union', 'withquery'];

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(ExpressionTypeAnalyzer $expressionTypeAnalyzer)
    {
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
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
     * Returns the calls that follow `find()` of a model in the chain by their lowercase names, or `null` when the chain
     * starts with anything else or has a method of the user's query class, which may set up the query in any way. The
     * last call of a method comes first.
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

        return $this->isFindCall($query, $scope) ? $calls : null;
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

    private function isFindCall(Expr $expr, Scope $scope): bool
    {
        if (!$expr instanceof StaticCall || !$expr->class instanceof Name || !$expr->name instanceof Identifier) {
            return false;
        }

        if ($expr->name->toLowerString() !== self::METHOD_FIND) {
            return false;
        }

        return $this->expressionTypeAnalyzer->isClassNameOf($scope->resolveName($expr->class), ActiveRecord::class);
    }
}
