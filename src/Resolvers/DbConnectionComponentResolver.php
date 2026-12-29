<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use Closure;
use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\YiiAppAnalyzer;
use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\ReferencedClassFinder;
use MSpirkov\Yii2\PHPStan\Trackers\FileDependencyTracker;
use MSpirkov\Yii2\PHPStan\Visitors\VariableValueVisitor;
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
use PHPStan\Type\Type;
use yii\base\Application;
use yii\db\ActiveRecord;

/**
 * Resolves the ID of the application component that a DB connection is, from an expression like `Yii::$app->db`, from
 * `getDb()` of an Active Record model or from a call that runs an `ActiveQuery`. The ID is `null` when the code doesn't
 * tell it.
 *
 * @internal
 */
final class DbConnectionComponentResolver
{
    private const METHOD_GET = 'get';
    private const METHOD_GET_DB = 'getDb';

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private ClassNodeFinder $classNodeFinder;

    private ComponentGetterResolver $componentGetterResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private FileDependencyTracker $fileDependencyTracker;

    private ReferencedClassFinder $referencedClassFinder;

    private ReflectionProvider $reflectionProvider;

    private YiiAppAnalyzer $yiiAppAnalyzer;

    /** @var array<string, string|null> by the class that declares `getDb()` */
    private array $resolvedDeclarations = [];

    /** @var array<string, array<string, string>> the classes that the declarations refer to, by the same keys */
    private array $referencedClasses = [];

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        ClassNodeFinder $classNodeFinder,
        ComponentGetterResolver $componentGetterResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        FileDependencyTracker $fileDependencyTracker,
        ReferencedClassFinder $referencedClassFinder,
        ReflectionProvider $reflectionProvider,
        YiiAppAnalyzer $yiiAppAnalyzer
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->classNodeFinder = $classNodeFinder;
        $this->componentGetterResolver = $componentGetterResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->fileDependencyTracker = $fileDependencyTracker;
        $this->referencedClassFinder = $referencedClassFinder;
        $this->reflectionProvider = $reflectionProvider;
        $this->yiiAppAnalyzer = $yiiAppAnalyzer;
    }

    /**
     * Returns the component IDs of the connections that a call like `count()` may run the `ActiveQuery` on: the one
     * passed at the position, or else those of its models. Empty when nothing is known about them.
     *
     * @return list<string|null>
     */
    public function resolveQueryCall(MethodCall $methodCall, int $dbArgPosition, Type $queryType, Scope $scope): array
    {
        $args = $methodCall->getArgs();
        foreach ($args as $arg) {
            // The unpacked arguments may include the connection
            if ($arg->unpack) {
                return [];
            }
        }

        $dbArg = $args[$dbArgPosition] ?? null;
        if ($dbArg !== null && !$scope->getType($dbArg->value)->isNull()->yes()) {
            return [$this->resolveExpression($dbArg->value, $scope)];
        }

        $ids = [];
        $modelType = $this->activeRecordRelationAnalyzer->getQueryModelType($queryType);
        foreach ($modelType->getObjectClassReflections() as $modelClass) {
            $ids[] = $this->resolveModel($modelClass, $scope);
        }

        return $ids;
    }

    public function resolveExpression(Expr $expr, Scope $scope): ?string
    {
        // `$db` after `$db = Yii::$app->db`
        $value = $expr->getAttribute(VariableValueVisitor::ATTRIBUTE);
        if ($value instanceof Expr) {
            $expr = $value;
        }

        // `Post::getDb()`
        if ($expr instanceof StaticCall) {
            return $this->resolveGetDbCall($expr, $scope);
        }

        return $this->resolveComponentId(
            $expr,
            fn(Expr $var): bool => $this->yiiAppAnalyzer->isPropertyFetch($var, $scope),
            fn(Expr $id): ?string => $this->expressionValueResolver->getSingleStringValue($id, $scope),
            $scope
        );
    }

    /**
     * Resolves the component that `getDb()` of the model returns.
     */
    public function resolveModel(ClassReflection $classReflection, Scope $scope): ?string
    {
        if (!$this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, ActiveRecord::class)) {
            return null;
        }

        // Stands for any of its subclasses, each of which may use its own connection
        if ($classReflection->isAbstract() || $classReflection->getName() === ActiveRecord::class) {
            return null;
        }

        $this->fileDependencyTracker->trackMethod($classReflection, self::METHOD_GET_DB, $scope);
        $declaringClass = $classReflection->getNativeMethod(self::METHOD_GET_DB)->getDeclaringClass();
        $key = $declaringClass->getName();
        if (!array_key_exists($key, $this->resolvedDeclarations)) {
            $expr = $this->classNodeFinder->findSingleReturnExpression($declaringClass, self::METHOD_GET_DB);
            $this->resolvedDeclarations[$key] = $expr === null
                ? null
                : $this->resolveReturnExpression($expr, $declaringClass, $scope);

            $this->referencedClasses[$key] = $expr === null
                ? []
                : $this->referencedClassFinder->find([$expr], $declaringClass);
        }

        $this->fileDependencyTracker->trackReferencedClasses($this->referencedClasses[$key], $scope);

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

        return count($classReflections) === 1 ? $this->resolveModel($classReflections[0], $scope) : null;
    }

    private function resolveReturnExpression(Expr $expr, ClassReflection $declaringClass, Scope $scope): ?string
    {
        $context = InitializerExprContext::fromClassReflection($declaringClass);

        return $this->resolveComponentId(
            $expr,
            fn(Expr $var): bool => $this->yiiAppAnalyzer->findYiiClassName($var) !== null,
            fn(Expr $id): ?string => $this->expressionValueResolver->getSingleInitializerStringValue($id, $context),
            $scope
        );
    }

    /**
     * Resolves `->db`, `->get('db')` and `->getDb()` of the application.
     *
     * @param Closure(Expr): bool $isApplication
     * @param Closure(Expr): ?string $getStringValue
     */
    private function resolveComponentId(
        Expr $expr,
        Closure $isApplication,
        Closure $getStringValue,
        Scope $scope
    ): ?string {
        if (!$expr instanceof PropertyFetch && !$expr instanceof MethodCall) {
            return null;
        }

        if (!$expr->name instanceof Identifier || !$isApplication($expr->var)) {
            return null;
        }

        if ($expr instanceof PropertyFetch) {
            return $expr->name->toString();
        }

        if ($expr->name->toLowerString() !== self::METHOD_GET) {
            return $this->resolveApplicationGetter($expr->name->toString(), $scope);
        }

        // `get(...)` creates a closure instead of returning the component
        $idArg = $expr->isFirstClassCallable() ? null : $expr->getArgs()[0] ?? null;

        return $idArg === null ? null : $getStringValue($idArg->value);
    }

    private function resolveApplicationGetter(string $methodName, Scope $scope): ?string
    {
        $applicationReflection = $this->reflectionProvider->getClass(Application::class);
        $getter = $this->componentGetterResolver->resolve($applicationReflection, $methodName, $scope);

        return $getter['id'] ?? null;
    }
}
