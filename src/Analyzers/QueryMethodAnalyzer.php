<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\MethodScopeNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\ReferencedClassFinder;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryCreationResolver;
use MSpirkov\Yii2\PHPStan\Trackers\MethodDependencyTracker;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use yii\db\ActiveRecord;

/**
 * Analyzes the methods that return an `ActiveQuery`: reads from the body of a method like `find()` of a repository
 * whether the query has the rows of the model's table as they are. `canBeIndexed` of such a query tells whether the body
 * calls `indexBy()`, which only changes the keys of the rows.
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
    private const METHOD_FIND = 'find';
    private const METHOD_INDEX_BY = 'indexby';

    private ClassNodeFinder $classNodeFinder;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private MethodDependencyTracker $methodDependencyTracker;

    private MethodScopeNodeFinder $methodScopeNodeFinder;

    private QueryClassMethodAnalyzer $queryClassMethodAnalyzer;

    private QueryCreationResolver $queryCreationResolver;

    private ReferencedClassFinder $referencedClassFinder;

    /** @var array<string, PlainQuery|null> by the classes, with their type arguments, and the name of the method */
    private array $resolvedMethods = [];

    public function __construct(
        ClassNodeFinder $classNodeFinder,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        MethodDependencyTracker $methodDependencyTracker,
        MethodScopeNodeFinder $methodScopeNodeFinder,
        QueryClassMethodAnalyzer $queryClassMethodAnalyzer,
        QueryCreationResolver $queryCreationResolver,
        ReferencedClassFinder $referencedClassFinder
    ) {
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->methodDependencyTracker = $methodDependencyTracker;
        $this->methodScopeNodeFinder = $methodScopeNodeFinder;
        $this->queryClassMethodAnalyzer = $queryClassMethodAnalyzer;
        $this->queryCreationResolver = $queryCreationResolver;
        $this->referencedClassFinder = $referencedClassFinder;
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
            $this->methodDependencyTracker->addMethod($key, $calledClass, $declaringClass);
            $this->resolvedMethods[$key] = $this->resolveBody($key, $declaringClass, $calledClass, $methodName, $scope);
        }

        $this->methodDependencyTracker->track($key, $callerKey, $scope);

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
        $this->methodDependencyTracker->addReferencedClasses(
            $key,
            $this->referencedClassFinder->find($stmts, $declaringClass)
        );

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
            $body['key'],
            $scope
        );
    }

    /**
     * @param PlainQuery|null $query
     * @param list<string> $methodNames the lowercase names of the methods called on the query
     * @param string $key the key of the method whose body calls them
     *
     * @return PlainQuery|null
     */
    private function keepIfPlain(?array $query, array $methodNames, string $key, Scope $scope): ?array
    {
        if ($query === null || $this->queryClassMethodAnalyzer->canChangeRows($methodNames)) {
            return null;
        }

        foreach ($query['queryTypes'] as $queryType) {
            foreach ($methodNames as $methodName) {
                $method = $this->queryClassMethodAnalyzer->resolveMethod($queryType, $methodName, $scope, $key);
                if ($method === null) {
                    return null;
                }

                $query['canBeIndexed'] = $query['canBeIndexed'] || $method['canBeIndexed'];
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

        $queryClass = $this->queryCreationResolver->resolve($expr, $body['declaringClass']);
        if ($queryClass !== null) {
            return [
                'queryTypes' => [new ObjectType($queryClass->getName())],
                'modelName' => null,
                'canBeIndexed' => false,
            ];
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
        $classReflection = $this->expressionTypeAnalyzer->resolveThisMethodClass($methodName, $body['declaringClass'], $body['calledClass']);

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

        return $this->keepIfPlain(
            $this->resolveExpressions($createdExprs, $body, $scope),
            $methodNames,
            $body['key'],
            $scope
        );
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
        $this->methodDependencyTracker->addReferencedClasses(
            $body['key'],
            [$modelClass->getName() => $modelClass->getName()]
        );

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
}
