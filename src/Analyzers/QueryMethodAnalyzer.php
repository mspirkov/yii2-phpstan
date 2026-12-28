<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\MethodScopeNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\ReferencedClassFinder;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use MSpirkov\Yii2\PHPStan\Trackers\FileDependencyTracker;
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
use yii\BaseYii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\Query;

/**
 * Analyzes the methods of an `ActiveQuery` and the methods that return one: reads from the body of a method like
 * `find()` of a repository whether the query has the rows of the model's table as they are. `canBeIndexed` of such a
 * query tells whether the body calls `indexBy()`, which only changes the keys of the rows.
 *
 * @internal
 *
 * @phpstan-type PlainQuery array{queryTypes: non-empty-list<Type>, modelName: string|null, canBeIndexed: bool}
 * @phpstan-type MethodBody array{
 *     key: string,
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
    private const METHOD_INDEX_BY = 'indexby';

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

    private ClassNodeFinder $classNodeFinder;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private FileDependencyTracker $fileDependencyTracker;

    private MethodScopeNodeFinder $methodScopeNodeFinder;

    private ReferencedClassFinder $referencedClassFinder;

    /** @var array<string, PlainQuery|null> by the classes, with their type arguments, and the name of the method */
    private array $resolvedMethods = [];

    /** @var array<string, array<string, string>> the files that the resolved methods were read from, by the same keys */
    private array $methodFiles = [];

    /** @var array<string, array<string, string>> the classes that the resolved methods refer to, by the same keys */
    private array $referencedClasses = [];

    public function __construct(
        ClassNodeFinder $classNodeFinder,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        FileDependencyTracker $fileDependencyTracker,
        MethodScopeNodeFinder $methodScopeNodeFinder,
        ReferencedClassFinder $referencedClassFinder
    ) {
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->fileDependencyTracker = $fileDependencyTracker;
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
     * Returns the query of `find()` of the model when it has the rows of the table as they are: it's the method of Yii
     * itself, or its body only creates such a query and calls methods like `andWhere()` on it.
     *
     * @return PlainQuery|null
     */
    public function resolveFind(ClassReflection $modelClass, Scope $scope): ?array
    {
        return $this->resolveQuery($modelClass, self::METHOD_FIND, $modelClass, $scope);
    }

    /**
     * Returns the query of the model that the method returns with the rows of the table as they are, provided that
     * `find()` of the model does, or `null` when the body of the method doesn't tell that, e.g. for an abstract one.
     *
     * @return PlainQuery|null
     */
    public function resolveQuery(
        ClassReflection $classReflection,
        string $methodName,
        ClassReflection $modelClass,
        Scope $scope
    ): ?array {
        $query = $this->resolveMethod($classReflection, $classReflection, $methodName, $scope);

        return $query !== null && in_array($query['modelName'], [null, $modelClass->getName()], true) ? $query : null;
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
        $declaredClassNames = $declaredType->getObjectClassNames();
        foreach ($query['queryTypes'] as $queryType) {
            if ($queryType->getObjectClassNames() === $declaredClassNames) {
                continue;
            }

            if (!$this->areYiiMethods($queryType, array_merge(self::RUN_METHODS, $methodNames), $scope)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the query that the method returns, or `null` when it may change the rows in any way. The name of the model
     * is `null` when only the type of the method tells it.
     *
     * @param ClassReflection $calledClass the class that `static` stands for in the method
     * @param string|null $callerKey the key of the method whose body calls this one, `null` for a call in the analysed code
     *
     * @return PlainQuery|null
     */
    private function resolveMethod(
        ClassReflection $classReflection,
        ClassReflection $calledClass,
        string $methodName,
        Scope $scope,
        ?string $callerKey = null
    ): ?array {
        if (!$classReflection->hasNativeMethod($methodName)) {
            return null;
        }

        $method = $classReflection->getNativeMethod($methodName);
        $declaringClass = $method->getDeclaringClass();
        if ($declaringClass->getName() === ActiveRecord::class && strtolower($methodName) === self::METHOD_FIND) {
            return [
                'queryTypes' => [$method->getOnlyVariant()->getReturnType()],
                'modelName' => $calledClass->getName(),
                'canBeIndexed' => false,
            ];
        }

        // The keys include the type arguments, since the model of a generic repository comes from them
        $key = implode('|', [$declaringClass->getCacheKey(), $calledClass->getCacheKey(), strtolower($methodName)]);
        if (!array_key_exists($key, $this->resolvedMethods)) {
            // Stops the methods that call each other
            $this->resolvedMethods[$key] = null;
            $this->methodFiles[$key] = $this->fileDependencyTracker->getFiles($calledClass, $declaringClass);
            $this->referencedClasses[$key] = [];
            $this->resolvedMethods[$key] = $this->resolveBody($key, $declaringClass, $calledClass, $methodName, $scope);
        }

        if ($callerKey === null) {
            foreach ($this->methodFiles[$key] as $file) {
                $this->fileDependencyTracker->trackFile($file, $scope);
            }

            $this->fileDependencyTracker->trackReferencedClasses($this->referencedClasses[$key], $scope);
        } else {
            $this->methodFiles[$callerKey] = array_merge($this->methodFiles[$callerKey], $this->methodFiles[$key]);
            $this->referencedClasses[$callerKey] = array_merge(
                $this->referencedClasses[$callerKey],
                $this->referencedClasses[$key]
            );
        }

        return $this->resolvedMethods[$key];
    }

    /**
     * @return PlainQuery|null
     */
    private function resolveBody(
        string $key,
        ClassReflection $declaringClass,
        ClassReflection $calledClass,
        string $methodName,
        Scope $scope
    ): ?array {
        $method = $this->classNodeFinder->findMethod($declaringClass, $methodName);
        if ($method === null) {
            return null;
        }

        $stmts = $method->stmts ?? [];
        $this->referencedClasses[$key] = $this->referencedClassFinder->find($stmts, $declaringClass);

        $parameters = [];
        foreach ($method->params as $param) {
            if ($param->var instanceof Variable && is_string($param->var->name)) {
                $parameters[] = $param->var->name;
            }
        }

        $body = [
            'key' => $key,
            'declaringClass' => $declaringClass,
            'calledClass' => $calledClass,
            'parameters' => $parameters,
            'nodes' => $this->methodScopeNodeFinder->find($stmts),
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
        $canBeIndexed = false;
        foreach ($exprs as $expr) {
            $query = $expr === null ? null : $this->resolveExpression($expr, $body, $scope);
            if ($query === null) {
                return null;
            }

            $queryTypes = array_merge($queryTypes, $query['queryTypes']);
            $canBeIndexed = $canBeIndexed || $query['canBeIndexed'];
            if ($query['modelName'] !== null) {
                $modelNames[$query['modelName']] = $query['modelName'];
            }
        }

        if ($queryTypes === [] || count($modelNames) > 1) {
            return null;
        }

        return [
            // Not a union, in which an `ActiveQuery` would absorb a query class with its own methods
            'queryTypes' => $queryTypes,
            'modelName' => array_values($modelNames)[0] ?? null,
            'canBeIndexed' => $canBeIndexed,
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

        foreach ($query['queryTypes'] as $queryType) {
            if (!$this->areYiiMethods($queryType, $methodNames, $scope)) {
                return null;
            }
        }

        if (in_array(self::METHOD_INDEX_BY, $methodNames, true)) {
            $query['canBeIndexed'] = true;
        }

        return $query;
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
            if ($this->expressionValueResolver->isThisExpression($expr->var)) {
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
                ? $this->resolveThisCall($expr->name->toString(), $body, $scope)
                : null;
        }

        $queryClassName = $this->resolveCreatedClassName($expr, $body['declaringClass']);
        if ($queryClassName !== null) {
            return $this->resolveCreatedQuery($queryClassName);
        }

        return $expr instanceof StaticCall ? $this->resolveStaticCall($expr, $body, $scope) : null;
    }

    /**
     * @param MethodBody $body
     *
     * @return PlainQuery|null
     */
    private function resolveThisCall(string $methodName, array $body, Scope $scope): ?array
    {
        $classReflection = $body['calledClass'];
        $declaringClass = $body['declaringClass'];

        // PHP calls the private method of the class with the calling code, even when a subclass has one of that name
        if ($declaringClass->hasNativeMethod($methodName)) {
            $method = $declaringClass->getNativeMethod($methodName);
            if ($method->isPrivate() && $method->getDeclaringClass()->getName() === $declaringClass->getName()) {
                $classReflection = $declaringClass;
            }
        }

        return $this->resolveMethod($classReflection, $body['calledClass'], $methodName, $scope, $body['key']);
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
            $isAssigned = $expr instanceof Assign && $this->expressionValueResolver->isVariableNamed($expr->var, $name);
            if ($expr instanceof Assign && $isAssigned) {
                ++$knownUseCount;
                $expr = $expr->expr;
            }

            $chain = $expr === null ? null : $this->splitChain($expr);
            if ($chain !== null && $this->expressionValueResolver->isVariableNamed($chain['start'], $name)) {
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
                ? $this->resolveDynamicFind($call->class, $body, $scope)
                : null;
        }

        // `static`, `self` and `parent` pass on the class that the method is called on
        $calledClass = $body['calledClass'];
        switch ($call->class->toLowerString()) {
            case 'static':
                $classReflection = $calledClass;

                break;
            case 'self':
                $classReflection = $body['declaringClass'];

                break;
            case 'parent':
                $classReflection = $body['declaringClass']->getParentClass();

                break;
            default:
                $classReflection = (new ObjectType($call->class->toString()))->getClassReflection();
                $calledClass = $classReflection;
        }

        return $classReflection === null || $calledClass === null
            ? null
            : $this->resolveMethod($classReflection, $calledClass, $methodName, $scope, $body['key']);
    }

    /**
     * Resolves `find()` of the model whose class is in a property, e.g. `$this->modelClass::find()`. The property may
     * hold a subclass of the model in its type, so the model itself stays unknown. The rows are still resolved for the
     * model in the type, since a repository is rarely created for a subclass of it.
     *
     * @param MethodBody $body
     *
     * @return PlainQuery|null
     */
    private function resolveDynamicFind(Expr $class, array $body, Scope $scope): ?array
    {
        if (!$class instanceof PropertyFetch || !$class->name instanceof Identifier) {
            return null;
        }

        $propertyName = $class->name->toString();
        if (!$this->expressionValueResolver->isThisExpression($class->var)) {
            return null;
        }

        $propertyType = $this->resolveThisPropertyType($propertyName, $body);
        if ($propertyType === null) {
            return null;
        }

        $modelClass = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType(
            $propertyType->getObjectTypeOrClassStringObjectType(),
            ActiveRecord::class
        );

        if ($modelClass === null) {
            return null;
        }

        // Only the type of the property names the model, not the body of the method
        $this->referencedClasses[$body['key']][$modelClass->getName()] = $modelClass->getName();
        $query = $this->resolveMethod($modelClass, $modelClass, self::METHOD_FIND, $scope, $body['key']);

        return $query === null ? null : array_merge($query, ['modelName' => null]);
    }

    /**
     * @param MethodBody $body
     */
    private function resolveThisPropertyType(string $propertyName, array $body): ?Type
    {
        // Like a private method, a private property is the one of the class with the calling code
        $declaringClass = $body['declaringClass'];
        if ($declaringClass->hasNativeProperty($propertyName)) {
            $property = $declaringClass->getNativeProperty($propertyName);
            if ($property->isPrivate() && $property->getDeclaringClass()->getName() === $declaringClass->getName()) {
                return $property->getReadableType();
            }
        }

        return $body['calledClass']->hasNativeProperty($propertyName)
            ? $body['calledClass']->getNativeProperty($propertyName)->getReadableType()
            : null;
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

        return $hasYiiInitialization ? ['queryTypes' => [$queryType], 'modelName' => null, 'canBeIndexed' => false] : null;
    }

    /**
     * Returns the class that `new PostQuery(static::class)` or `Yii::createObject(PostQuery::class, [static::class])`
     * creates, or `null` for any other expression, also with a config, which may set up the query, or with unpacked
     * arguments, which may include one.
     */
    private function resolveCreatedClassName(Expr $expr, ClassReflection $declaringClass): ?string
    {
        if ($expr instanceof New_ && $expr->class instanceof Name) {
            $modelArg = $expr->args[0] ?? null;
            if (count($expr->args) !== 1 || !$modelArg instanceof Arg || $modelArg->unpack) {
                return null;
            }

            return $expr->class->toString();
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
        if (!$classArg instanceof Arg || !$paramsArg instanceof Arg || $paramsArg->unpack) {
            return null;
        }

        if (!$paramsArg->value instanceof Array_ || count($paramsArg->value->items) !== 1) {
            return null;
        }

        if ($paramsArg->value->items[0]->unpack) {
            return null;
        }

        return $this->expressionValueResolver->getSingleInitializerStringValue(
            $classArg->value,
            InitializerExprContext::fromClassReflection($declaringClass)
        );
    }
}
