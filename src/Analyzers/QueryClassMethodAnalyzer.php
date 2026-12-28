<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\MethodScopeNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\ReferencedClassFinder;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use MSpirkov\Yii2\PHPStan\Trackers\MethodDependencyTracker;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Analyzes the methods of an `ActiveQuery`: tells Yii's own methods from those of the user's query class, e.g. `active()`,
 * and reads from the body of the latter whether it's plain, i.e. returns the same query and only calls methods like
 * `andWhere()` on it. `canBeIndexed` of such a method tells whether the body calls `indexBy()`, which only changes the keys
 * of the rows.
 *
 * @internal
 *
 * @phpstan-type PlainMethod array{canBeIndexed: bool}
 */
final class QueryClassMethodAnalyzer
{
    private const METHOD_INDEX_BY = 'indexby';
    private const METHOD_PREPARE = 'prepare';

    /** The groupings that add a row with the totals, also when the table has no rows */
    private const TOTALS_PATTERN = '/\b(?:cube|grouping\s+sets|rollup)\b/i';

    /** @var array<string, string> the methods of Yii that call another one, which a query class may override */
    private const DELEGATED_METHODS = [
        'andfiltercompare' => 'andfilterwhere',
        'andfilterhaving' => 'andhaving',
        'andfilterwhere' => 'andwhere',
        'filterhaving' => 'having',
        'filterwhere' => 'where',
        'innerjoinwith' => 'joinwith',
        'orfilterhaving' => 'orhaving',
        'orfilterwhere' => 'orwhere',
    ];

    /** @var list<string> the lowercase names of the methods that set the groups */
    private const GROUP_METHODS = ['addgroupby', 'groupby'];

    /** @var list<string> the lowercase names of the methods that return the same query and leave its rows as they are */
    private const PLAIN_METHODS = [
        'addgroupby',
        'addorderby',
        'addparams',
        'alias',
        'andfiltercompare',
        'andfilterhaving',
        'andfilterwhere',
        'andhaving',
        'andoncondition',
        'andwhere',
        'cache',
        'distinct',
        'filterhaving',
        'filterwhere',
        'groupby',
        'having',
        'indexby',
        'innerjoin',
        'leftjoin',
        'limit',
        'nocache',
        'offset',
        'oncondition',
        'orderby',
        'orfilterhaving',
        'orfilterwhere',
        'orhaving',
        'oroncondition',
        'orwhere',
        'params',
        'where',
    ];

    /** @var list<string> the lowercase names of the methods that only read the query and don't return it */
    private const READ_METHODS = ['getprimarytablename', 'gettablenameandalias', 'gettablesusedinfrom'];

    /** @var list<string> the lowercase names of the methods that change the rows of a query or how it returns them */
    private const ROW_METHODS = [
        'addselect',
        'asarray',
        'emulateexecution',
        'from',
        'innerjoinwith',
        'inverseof',
        'join',
        'joinwith',
        'rightjoin',
        'select',
        'union',
        'with',
        'withquery',
    ];

    private ClassNodeFinder $classNodeFinder;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private MethodDependencyTracker $methodDependencyTracker;

    private MethodScopeNodeFinder $methodScopeNodeFinder;

    private ReferencedClassFinder $referencedClassFinder;

    /** @var array<string, PlainMethod|null> by the classes, with their type arguments, and the name of the method */
    private array $resolvedMethods = [];

    public function __construct(
        ClassNodeFinder $classNodeFinder,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        MethodDependencyTracker $methodDependencyTracker,
        MethodScopeNodeFinder $methodScopeNodeFinder,
        ReferencedClassFinder $referencedClassFinder
    ) {
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->methodDependencyTracker = $methodDependencyTracker;
        $this->methodScopeNodeFinder = $methodScopeNodeFinder;
        $this->referencedClassFinder = $referencedClassFinder;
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
     * Whether the query class overrides `prepare()`, which Yii calls before it runs the query, so that it may still change
     * the rows after all the calls in the chain.
     */
    public function hasOwnPreparation(Type $queryType, Scope $scope): bool
    {
        return !$this->isYiiMethod($queryType, self::METHOD_PREPARE, $scope);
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
     * Whether Yii's own method of the name returns the same query and leaves its rows as they are.
     */
    public function isPlainMethodName(string $methodName): bool
    {
        return in_array($methodName, self::PLAIN_METHODS, true);
    }

    /**
     * Whether the string surely groups by a column or an expression, and without rows for the totals.
     */
    public function isPlainGroup(string $group): bool
    {
        return trim($group) !== '' && preg_match(self::TOTALS_PATTERN, $group) !== 1;
    }

    /**
     * Resolves a method called on a query of the type. Any method of Yii is taken for a plain one here, since its name
     * tells what it does, unless it calls a method that the query class overrides in another way.
     *
     * @param string|null $callerKey the key of the method whose body calls this one, `null` for a call in the analysed code
     *
     * @return PlainMethod|null `null` for a method of the query class that isn't plain
     */
    public function resolveMethod(
        Type $queryType,
        string $methodName,
        Scope $scope,
        ?string $callerKey = null
    ): ?array {
        $queryClass = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType($queryType, ActiveQuery::class);
        if ($queryClass === null) {
            return null;
        }

        if (!$this->isYiiMethod($queryType, $methodName, $scope)) {
            return $this->resolveOwnMethod($queryClass, $queryClass, $methodName, $scope, $callerKey);
        }

        $delegatedMethod = self::DELEGATED_METHODS[$methodName] ?? null;

        return $delegatedMethod === null
            ? ['canBeIndexed' => false]
            : $this->resolveMethod($queryType, $delegatedMethod, $scope, $callerKey);
    }

    /**
     * Resolves a method that a query class of the user declares, or returns `null` when its body doesn't tell that it
     * returns the same query with the rows as they are, e.g. for an abstract one or one from a `@method` tag.
     *
     * @param ClassReflection $calledClass the class of `$this` in the method
     *
     * @return PlainMethod|null
     */
    private function resolveOwnMethod(
        ClassReflection $queryClass,
        ClassReflection $calledClass,
        string $methodName,
        Scope $scope,
        ?string $callerKey
    ): ?array {
        if (!$queryClass->hasNativeMethod($methodName)) {
            return null;
        }

        $declaringClass = $queryClass->getNativeMethod($methodName)->getDeclaringClass();

        // The prefix tells the method from the same one read as a method that creates a query
        $key = implode('|', [
            '$this',
            $declaringClass->getCacheKey(),
            $calledClass->getCacheKey(),
            strtolower($methodName),
        ]);

        if (!array_key_exists($key, $this->resolvedMethods)) {
            // Stops the methods that call each other
            $this->resolvedMethods[$key] = null;
            $this->methodDependencyTracker->addMethod($key, $calledClass, $declaringClass);
            $this->resolvedMethods[$key] = $this->resolveOwnMethodBody(
                $key,
                $declaringClass,
                $calledClass,
                $methodName,
                $scope
            );
        }

        $this->methodDependencyTracker->track($key, $callerKey, $scope);

        return $this->resolvedMethods[$key];
    }

    /**
     * Reads the body in which `$this` is the query itself, so that any statement may change it. Each use of `$this` must
     * be a chain of plain calls that is a statement or is returned, or a call that only reads the query.
     *
     * @return PlainMethod|null
     */
    private function resolveOwnMethodBody(
        string $key,
        ClassReflection $declaringClass,
        ClassReflection $calledClass,
        string $methodName,
        Scope $scope
    ): ?array {
        $method = $this->classNodeFinder->findMethod($declaringClass, $methodName);
        $stmts = $method === null ? [] : $method->stmts ?? [];
        $this->methodDependencyTracker->addReferencedClasses(
            $key,
            $this->referencedClassFinder->find($stmts, $declaringClass)
        );

        $calls = [];
        $hasReturn = false;
        $knownUseCount = 0;
        foreach ($this->methodScopeNodeFinder->find($stmts) as $node) {
            if ($node instanceof MethodCall && $this->isReadCall($node, $calledClass, $scope)) {
                ++$knownUseCount;
            }

            if (!$node instanceof Expression && !$node instanceof Return_) {
                continue;
            }

            $chainCalls = $node->expr === null ? null : $this->splitThisChain($node->expr);
            if ($chainCalls !== null) {
                ++$knownUseCount;
                $calls = array_merge($calls, $chainCalls);
            } elseif ($node instanceof Return_) {
                return null;
            }

            $hasReturn = $hasReturn || $node instanceof Return_;
        }

        // Unlike the calls above, the uses are also looked for in closures, which have the same `$this`
        $uses = (new NodeFinder())->find($stmts, fn(Node $node): bool => $this->canUseThis($node, $declaringClass));
        if (!$hasReturn || count($uses) !== $knownUseCount) {
            return null;
        }

        $canBeIndexed = false;
        foreach ($calls as $call) {
            $calledMethod = $this->resolveBodyCall($call, $key, $declaringClass, $calledClass, $scope);
            if ($calledMethod === null) {
                return null;
            }

            $canBeIndexed = $canBeIndexed || $calledMethod['canBeIndexed'];
        }

        return ['canBeIndexed' => $canBeIndexed];
    }

    /**
     * Returns the calls of a chain on `$this`, which may start with `parent::<method>()`, or `null` for any other
     * expression. Empty for `$this` itself.
     *
     * @return list<MethodCall|StaticCall>|null
     */
    private function splitThisChain(Expr $expr): ?array
    {
        $calls = [];
        while ($expr instanceof MethodCall && $expr->name instanceof Identifier && !$expr->isFirstClassCallable()) {
            $calls[] = $expr;
            $expr = $expr->var;
        }

        if ($expr instanceof StaticCall && $this->isParentCall($expr) && !$expr->isFirstClassCallable()) {
            $calls[] = $expr;

            return $calls;
        }

        return $this->expressionValueResolver->isThisExpression($expr) ? $calls : null;
    }

    private function isParentCall(StaticCall $call): bool
    {
        return $call->class instanceof Name && $call->class->toLowerString() === 'parent';
    }

    /**
     * Whether the call on `$this` only reads the query, e.g. the alias of its table for a condition.
     */
    private function isReadCall(MethodCall $call, ClassReflection $calledClass, Scope $scope): bool
    {
        if (!$call->name instanceof Identifier || !$this->expressionValueResolver->isThisExpression($call->var)) {
            return false;
        }

        $methodName = $call->name->toLowerString();

        return in_array($methodName, self::READ_METHODS, true)
            && $this->isYiiMethod($this->createObjectType($calledClass), $methodName, $scope);
    }

    /**
     * Whether the node gives the code access to `$this`: the variable itself or a call that passes it on without naming
     * it, e.g. `parent::select()`.
     */
    private function canUseThis(Node $node, ClassReflection $declaringClass): bool
    {
        // `$$name` may be any variable, and an included file has all of them
        if ($node instanceof Variable) {
            return !is_string($node->name) || $this->expressionValueResolver->isThisExpression($node);
        }

        if ($node instanceof Include_ || $node instanceof Eval_) {
            return true;
        }

        if (!$node instanceof StaticCall) {
            return false;
        }

        if (!$node->class instanceof Name) {
            return true;
        }

        $class = $this->resolveStaticCallClass($node->class, $declaringClass);
        if ($class === null) {
            return false;
        }

        // PHP passes `$this` on to a method of any class that it's an instance of, also a subclass, unless the method is
        // static
        if (!$declaringClass->is($class->getName()) && !$class->is($declaringClass->getName())) {
            return false;
        }

        if (!$node->name instanceof Identifier || !$class->hasNativeMethod($node->name->toString())) {
            return true;
        }

        return !$class->getNativeMethod($node->name->toString())->isStatic();
    }

    private function resolveStaticCallClass(Name $name, ClassReflection $declaringClass): ?ClassReflection
    {
        if ($name->toLowerString() === 'parent') {
            return $declaringClass->getParentClass();
        }

        return $name->isSpecialClassName()
            ? $declaringClass
            : (new ObjectType($name->toString()))->getClassReflection();
    }

    /**
     * Resolves a call on `$this` in the body of a query class's method.
     *
     * @param MethodCall|StaticCall $call
     *
     * @return PlainMethod|null
     */
    private function resolveBodyCall(
        Expr $call,
        string $key,
        ClassReflection $declaringClass,
        ClassReflection $calledClass,
        Scope $scope
    ): ?array {
        $parentClass = $declaringClass->getParentClass();
        if ($parentClass === null || !$call->name instanceof Identifier) {
            return null;
        }

        $methodName = $call->name->toLowerString();
        $queryClass = $call instanceof StaticCall
            ? $parentClass
            : $this->expressionTypeAnalyzer->resolveThisMethodClass($methodName, $declaringClass, $calledClass);

        if (!$this->isYiiMethod($this->createObjectType($queryClass), $methodName, $scope)) {
            return $this->resolveOwnMethod($queryClass, $calledClass, $methodName, $scope, $key);
        }

        if (!$this->isPlainMethodName($methodName)) {
            return null;
        }

        if (in_array($methodName, self::GROUP_METHODS, true) && !$this->hasPlainGroups($call, $declaringClass)) {
            return null;
        }

        if ($methodName === self::METHOD_INDEX_BY) {
            return ['canBeIndexed' => true];
        }

        // Yii calls the other method on `$this`, also after `parent::`
        $delegatedMethod = self::DELEGATED_METHODS[$methodName] ?? null;

        return $delegatedMethod === null
            ? ['canBeIndexed' => false]
            : $this->resolveMethod($this->createObjectType($calledClass), $delegatedMethod, $scope, $key);
    }

    /**
     * Whether the call in the body of a method surely groups by known columns or expressions, without rows for the
     * totals, in which a column may be `NULL`.
     *
     * @param MethodCall|StaticCall $call
     */
    private function hasPlainGroups(Expr $call, ClassReflection $declaringClass): bool
    {
        $arg = $call->getArgs()[0] ?? null;
        if ($arg === null || $arg->unpack) {
            return false;
        }

        $groups = [$arg->value];
        if ($arg->value instanceof Array_) {
            $groups = [];
            foreach ($arg->value->items as $item) {
                if ($item->unpack) {
                    return false;
                }

                $groups[] = $item->value;
            }
        }

        $context = InitializerExprContext::fromClassReflection($declaringClass);
        foreach ($groups as $group) {
            $value = $this->expressionValueResolver->getSingleInitializerStringValue($group, $context);
            if ($value === null || !$this->isPlainGroup($value)) {
                return false;
            }
        }

        return $groups !== [];
    }

    private function createObjectType(ClassReflection $classReflection): ObjectType
    {
        return new ObjectType($classReflection->getName(), null, $classReflection);
    }
}
