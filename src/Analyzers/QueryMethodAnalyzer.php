<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\MethodScopeNodeFinder;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\BaseYii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\Query;

/**
 * Analyzes the methods of an `ActiveQuery` and the methods that return one: reads from the body of a method like
 * `find()` of a repository whether the query has the rows of the model's table as they are.
 *
 * @internal
 *
 * @phpstan-type PlainQuery array{queryType: Type, modelName: string|null}
 * @phpstan-type MethodBody array{
 *     declaringClass: ClassReflection,
 *     calledClass: ClassReflection,
 *     parameters: list<string>,
 *     nodes: list<Node>,
 * }
 */
final class QueryMethodAnalyzer
{
    private const METHOD_CREATE_OBJECT = 'createobject';
    private const METHOD_FIND = 'find';

    private const VARIABLE_THIS = 'this';

    /** @var list<string> the methods in which a query class may set up every query it creates */
    private const INITIALIZATION_METHODS = ['__construct', 'init'];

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

    private MethodScopeNodeFinder $methodScopeNodeFinder;

    /** @var array<string, PlainQuery|null> by the classes and the name of the method */
    private array $resolvedMethods = [];

    public function __construct(
        ClassNodeFinder $classNodeFinder,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        MethodScopeNodeFinder $methodScopeNodeFinder
    ) {
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->methodScopeNodeFinder = $methodScopeNodeFinder;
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
     * one whose body only creates such a query and calls methods like `andWhere()` on it.
     */
    public function hasPlainFind(ClassReflection $modelClass, Scope $scope): bool
    {
        return $this->returnsPlainQueryOf($modelClass, self::METHOD_FIND, $modelClass, $scope);
    }

    /**
     * Whether the body of the method tells that it returns a query of the model with the rows of its table as they are,
     * provided that `find()` of the model does. A method without a readable body, e.g. an abstract one, tells nothing.
     */
    public function returnsPlainQueryOf(
        ClassReflection $classReflection,
        string $methodName,
        ClassReflection $modelClass,
        Scope $scope
    ): bool {
        $query = $this->resolveMethod($classReflection, $classReflection, $methodName, $scope);

        return $query !== null && in_array($query['modelName'], [null, $modelClass->getName()], true);
    }

    /**
     * Returns the query that the method returns, or `null` when it may change the rows in any way. The name of the model
     * is `null` when only the type of the method tells it.
     *
     * @param ClassReflection $calledClass the class that `static` stands for in the method
     *
     * @return PlainQuery|null
     */
    private function resolveMethod(
        ClassReflection $classReflection,
        ClassReflection $calledClass,
        string $methodName,
        Scope $scope
    ): ?array {
        if (!$classReflection->hasNativeMethod($methodName)) {
            return null;
        }

        $method = $classReflection->getNativeMethod($methodName);
        $declaringClass = $method->getDeclaringClass();
        if ($declaringClass->getName() === ActiveRecord::class && strtolower($methodName) === self::METHOD_FIND) {
            return [
                'queryType' => $method->getOnlyVariant()->getReturnType(),
                'modelName' => $calledClass->getName(),
            ];
        }

        $key = $declaringClass->getName() . '|' . $calledClass->getName() . '|' . strtolower($methodName);
        if (!array_key_exists($key, $this->resolvedMethods)) {
            // Stops the methods that call each other
            $this->resolvedMethods[$key] = null;
            $this->resolvedMethods[$key] = $this->resolveBody($declaringClass, $calledClass, $methodName, $scope);
        }

        return $this->resolvedMethods[$key];
    }

    /**
     * @return PlainQuery|null
     */
    private function resolveBody(
        ClassReflection $declaringClass,
        ClassReflection $calledClass,
        string $methodName,
        Scope $scope
    ): ?array {
        $method = $this->classNodeFinder->findMethod($declaringClass, $methodName);
        if ($method === null) {
            return null;
        }

        $parameters = [];
        foreach ($method->params as $param) {
            if ($param->var instanceof Variable && is_string($param->var->name)) {
                $parameters[] = $param->var->name;
            }
        }

        $body = [
            'declaringClass' => $declaringClass,
            'calledClass' => $calledClass,
            'parameters' => $parameters,
            'nodes' => $this->methodScopeNodeFinder->find($method->stmts ?? []),
        ];

        $exprs = [];
        foreach ($body['nodes'] as $node) {
            if ($node instanceof Return_) {
                $exprs[] = $node->expr;
            }
        }

        return $this->resolveExpressions($exprs, $body, $scope);
    }

    /**
     * Returns the query that any of the expressions may be, or `null` when one of them isn't a plain query or they are
     * of different models.
     *
     * @param list<Expr|null> $exprs
     * @param MethodBody $body
     *
     * @return PlainQuery|null
     */
    private function resolveExpressions(array $exprs, array $body, Scope $scope): ?array
    {
        $queryTypes = [];
        $modelNames = [];
        foreach ($exprs as $expr) {
            $query = $expr === null ? null : $this->resolveExpression($expr, $body, $scope);
            if ($query === null) {
                return null;
            }

            $queryTypes[] = $query['queryType'];
            if ($query['modelName'] !== null) {
                $modelNames[$query['modelName']] = $query['modelName'];
            }
        }

        if ($queryTypes === [] || count($modelNames) > 1) {
            return null;
        }

        return [
            'queryType' => TypeCombinator::union(...$queryTypes),
            'modelName' => array_values($modelNames)[0] ?? null,
        ];
    }

    /**
     * @param MethodBody $body
     *
     * @return PlainQuery|null
     */
    private function resolveExpression(Expr $expr, array $body, Scope $scope): ?array
    {
        $chain = $this->splitChain($expr);

        return $this->keepIfPlain(
            $this->resolveChainStart($chain['start'], $body, $scope),
            $chain['methodNames'],
            $scope
        );
    }

    /**
     * @param PlainQuery|null $query
     * @param list<string> $methodNames the lowercase names of the methods called on the query
     *
     * @return PlainQuery|null
     */
    private function keepIfPlain(?array $query, array $methodNames, Scope $scope): ?array
    {
        if ($query === null || $this->canChangeRows($methodNames)) {
            return null;
        }

        return $this->areYiiMethods($query['queryType'], $methodNames, $scope) ? $query : null;
    }

    /**
     * Splits a chain of calls into the expression that gives the query, e.g. `Post::find()`, `$this->find()` or
     * `$query`, and the methods called on it.
     *
     * @return array{start: Expr, methodNames: list<string>} the names in lowercase
     */
    private function splitChain(Expr $expr): array
    {
        $methodNames = [];
        while ($expr instanceof MethodCall && $expr->name instanceof Identifier) {
            if ($this->isVariable($expr->var, self::VARIABLE_THIS)) {
                break;
            }

            $methodNames[] = $expr->name->toLowerString();
            $expr = $expr->var;
        }

        return ['start' => $expr, 'methodNames' => $methodNames];
    }

    /**
     * @param MethodBody $body
     *
     * @return PlainQuery|null
     */
    private function resolveChainStart(Expr $expr, array $body, Scope $scope): ?array
    {
        if ($expr instanceof Variable) {
            return is_string($expr->name) ? $this->resolveVariable($expr->name, $body, $scope) : null;
        }

        // Only a call on `$this` is left at the start of a chain, unless the name of the method is an expression
        if ($expr instanceof MethodCall) {
            return $expr->name instanceof Identifier
                ? $this->resolveMethod($body['calledClass'], $body['calledClass'], $expr->name->toString(), $scope)
                : null;
        }

        $queryClassName = $this->resolveCreatedClassName($expr, $body['declaringClass']);
        if ($queryClassName !== null) {
            return $this->resolveCreatedQuery($queryClassName);
        }

        return $expr instanceof StaticCall ? $this->resolveStaticCall($expr, $body, $scope) : null;
    }

    /**
     * Resolves the query that the variable holds wherever the body uses it. Each use must be a call on the variable that
     * is a statement, is returned or is assigned back to it, so that no other code can change the query.
     *
     * @param MethodBody $body
     *
     * @return PlainQuery|null
     */
    private function resolveVariable(string $name, array $body, Scope $scope): ?array
    {
        if (in_array($name, $body['parameters'], true)) {
            return null;
        }

        $createdExprs = [];
        $methodNames = [];
        $useCount = 0;
        $knownUseCount = 0;
        foreach ($body['nodes'] as $node) {
            // `$$name` may be any variable
            if ($node instanceof Variable && (!is_string($node->name) || $node->name === $name)) {
                ++$useCount;
            }

            if (!$node instanceof Expression && !$node instanceof Return_) {
                continue;
            }

            $expr = $node->expr;
            $isAssigned = $expr instanceof Assign && $this->isVariable($expr->var, $name);
            if ($expr instanceof Assign && $isAssigned) {
                ++$knownUseCount;
                $expr = $expr->expr;
            }

            $chain = $expr === null ? null : $this->splitChain($expr);
            if ($chain !== null && $this->isVariable($chain['start'], $name)) {
                ++$knownUseCount;
                $methodNames = array_merge($methodNames, $chain['methodNames']);
            } elseif ($isAssigned) {
                $createdExprs[] = $expr;
            }
        }

        if ($useCount !== $knownUseCount) {
            return null;
        }

        return $this->keepIfPlain($this->resolveExpressions($createdExprs, $body, $scope), $methodNames, $scope);
    }

    /**
     * @param MethodBody $body
     *
     * @return PlainQuery|null
     */
    private function resolveStaticCall(StaticCall $call, array $body, Scope $scope): ?array
    {
        if (!$call->name instanceof Identifier) {
            return null;
        }

        $methodName = $call->name->toString();
        if (!$call->class instanceof Name) {
            return strtolower($methodName) === self::METHOD_FIND
                ? $this->resolveDynamicFind($call->class, $body['calledClass'])
                : null;
        }

        // `static`, `self` and `parent` pass on the class that the method is called on
        switch ($call->class->toLowerString()) {
            case 'static':
                return $this->resolveMethod($body['calledClass'], $body['calledClass'], $methodName, $scope);
            case 'self':
                return $this->resolveMethod($body['declaringClass'], $body['calledClass'], $methodName, $scope);
            case 'parent':
                $parentClass = $body['declaringClass']->getParentClass();

                return $parentClass === null
                    ? null
                    : $this->resolveMethod($parentClass, $body['calledClass'], $methodName, $scope);
        }

        $classReflection = (new ObjectType($call->class->toString()))->getClassReflection();

        return $classReflection === null
            ? null
            : $this->resolveMethod($classReflection, $classReflection, $methodName, $scope);
    }

    /**
     * Resolves `find()` of the model whose class is in a property, e.g. `$this->modelClass::find()`. The property may
     * hold a subclass of the model in its type, so the model itself stays unknown.
     *
     * @return PlainQuery|null
     */
    private function resolveDynamicFind(Expr $class, ClassReflection $calledClass): ?array
    {
        if (!$class instanceof PropertyFetch || !$class->name instanceof Identifier) {
            return null;
        }

        $propertyName = $class->name->toString();
        if (!$this->isVariable($class->var, self::VARIABLE_THIS) || !$calledClass->hasNativeProperty($propertyName)) {
            return null;
        }

        $propertyType = $calledClass->getNativeProperty($propertyName)->getReadableType();
        $modelClass = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType(
            $propertyType->getObjectTypeOrClassStringObjectType(),
            ActiveRecord::class
        );

        if ($modelClass === null) {
            return null;
        }

        return [
            'queryType' => $modelClass->getNativeMethod(self::METHOD_FIND)->getOnlyVariant()->getReturnType(),
            'modelName' => null,
        ];
    }

    /**
     * @return PlainQuery|null
     */
    private function resolveCreatedQuery(string $queryClassName): ?array
    {
        $queryType = new ObjectType($queryClassName);
        $queryClass = $queryType->getClassReflection();
        if ($queryClass === null) {
            return null;
        }

        $hasYiiInitialization = $this->expressionTypeAnalyzer->hasMethodsOf(
            $queryClass,
            ActiveQuery::class,
            self::INITIALIZATION_METHODS
        );

        return $hasYiiInitialization ? ['queryType' => $queryType, 'modelName' => null] : null;
    }

    /**
     * Returns the class that `new PostQuery(static::class)` or `Yii::createObject(PostQuery::class, [static::class])`
     * creates, or `null` for any other expression, also with a config, which may set up the query.
     */
    private function resolveCreatedClassName(Expr $expr, ClassReflection $declaringClass): ?string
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

    private function isVariable(Expr $expr, string $name): bool
    {
        return $expr instanceof Variable && $expr->name === $name;
    }
}
