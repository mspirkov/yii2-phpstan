<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use Closure;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\YiiAppAnalyzer;
use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Reflection\ReflectionProvider;
use yii\base\Application;
use yii\db\ActiveRecord;

/**
 * Resolves the ID of the application component that a DB connection is, from an expression like `Yii::$app->db` or from
 * `getDb()` of an Active Record model. The ID is `null` when the code doesn't tell it.
 *
 * @internal
 */
final class DbConnectionComponentResolver
{
    private const METHOD_GET_DB = 'getDb';

    private ClassNodeFinder $classNodeFinder;

    private ComponentGetterResolver $componentGetterResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private ReflectionProvider $reflectionProvider;

    private YiiAppAnalyzer $yiiAppAnalyzer;

    /** @var array<string, string|null> by the class that declares `getDb()` */
    private array $resolvedDeclarations = [];

    public function __construct(
        ClassNodeFinder $classNodeFinder,
        ComponentGetterResolver $componentGetterResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        ReflectionProvider $reflectionProvider,
        YiiAppAnalyzer $yiiAppAnalyzer
    ) {
        $this->classNodeFinder = $classNodeFinder;
        $this->componentGetterResolver = $componentGetterResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->reflectionProvider = $reflectionProvider;
        $this->yiiAppAnalyzer = $yiiAppAnalyzer;
    }

    public function resolveExpression(Expr $expr, Scope $scope): ?string
    {
        // `Post::getDb()`
        if ($expr instanceof StaticCall) {
            return $this->resolveGetDbCall($expr, $scope);
        }

        return $this->resolveComponentId(
            $expr,
            fn(Expr $var): bool => $this->yiiAppAnalyzer->isPropertyFetch($var, $scope),
            fn(Expr $id): ?string => $this->expressionValueResolver->getSingleStringValue($id, $scope)
        );
    }

    /**
     * Resolves the component that `getDb()` of the model returns.
     */
    public function resolveModel(ClassReflection $classReflection): ?string
    {
        if (!$this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, ActiveRecord::class)) {
            return null;
        }

        // Stands for any of its subclasses, each of which may use its own connection
        if ($classReflection->isAbstract() || $classReflection->getName() === ActiveRecord::class) {
            return null;
        }

        $declaringClass = $classReflection->getNativeMethod(self::METHOD_GET_DB)->getDeclaringClass();
        $key = $declaringClass->getName();
        if (!array_key_exists($key, $this->resolvedDeclarations)) {
            $this->resolvedDeclarations[$key] = $this->resolveDeclaration($declaringClass);
        }

        return $this->resolvedDeclarations[$key];
    }

    private function resolveGetDbCall(StaticCall $call, Scope $scope): ?string
    {
        if (!$call->class instanceof Name || !$call->name instanceof Identifier) {
            return null;
        }

        if ($call->name->toLowerString() !== strtolower(self::METHOD_GET_DB)) {
            return null;
        }

        $classReflections = $scope->resolveTypeByName($call->class)->getObjectClassReflections();

        return count($classReflections) === 1 ? $this->resolveModel($classReflections[0]) : null;
    }

    private function resolveDeclaration(ClassReflection $declaringClass): ?string
    {
        $expr = $this->classNodeFinder->findSingleReturnExpression($declaringClass, self::METHOD_GET_DB);
        if ($expr === null) {
            return null;
        }

        $context = InitializerExprContext::fromClassReflection($declaringClass);

        return $this->resolveComponentId(
            $expr,
            fn(Expr $var): bool => $this->yiiAppAnalyzer->findYiiClassName($var) !== null,
            fn(Expr $id): ?string => $this->expressionValueResolver->getSingleInitializerStringValue($id, $context)
        );
    }

    /**
     * Resolves `->db`, `->get('db')` and `->getDb()` of the application.
     *
     * @param Closure(Expr): bool $isApplication
     * @param Closure(Expr): ?string $getStringValue
     */
    private function resolveComponentId(Expr $expr, Closure $isApplication, Closure $getStringValue): ?string
    {
        if (!$expr instanceof PropertyFetch && !$expr instanceof MethodCall) {
            return null;
        }

        if (!$expr->name instanceof Identifier || !$isApplication($expr->var)) {
            return null;
        }

        if ($expr instanceof PropertyFetch) {
            return $expr->name->toString();
        }

        if ($expr->name->toLowerString() !== 'get') {
            return $this->resolveApplicationGetter($expr->name->toString());
        }

        // `get(...)` creates a closure instead of returning the component
        $idArg = $expr->isFirstClassCallable() ? null : $expr->getArgs()[0] ?? null;

        return $idArg === null ? null : $getStringValue($idArg->value);
    }

    private function resolveApplicationGetter(string $methodName): ?string
    {
        $applicationReflection = $this->reflectionProvider->getClass(Application::class);
        $getter = $this->componentGetterResolver->resolve($applicationReflection, $methodName);

        return $getter['id'] ?? null;
    }
}
