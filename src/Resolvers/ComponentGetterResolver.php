<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\ReferencedClassFinder;
use MSpirkov\Yii2\PHPStan\Trackers\FileDependencyTracker;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Reflection\InitializerExprTypeResolver;

/**
 * Resolves a getter of a service locator, like `getMailer()` of an application, whose body only returns a component
 * through `get()`: `return $this->get('mailer');`. Such a getter returns what `get()` returns for the component ID.
 *
 * @internal
 */
final class ComponentGetterResolver
{
    private ClassNodeFinder $classNodeFinder;

    private ExpressionValueResolver $expressionValueResolver;

    private InitializerExprTypeResolver $initializerExprTypeResolver;

    private FileDependencyTracker $fileDependencyTracker;

    private ReferencedClassFinder $referencedClassFinder;

    /** @var array<string, array{id: string, nullable: bool}|null> by declaring class and method */
    private array $resolvedGetters = [];

    /** @var array<string, array<string, string>> the classes that the resolved getters refer to, by the same keys */
    private array $referencedClasses = [];

    public function __construct(
        ClassNodeFinder $classNodeFinder,
        ExpressionValueResolver $expressionValueResolver,
        InitializerExprTypeResolver $initializerExprTypeResolver,
        FileDependencyTracker $fileDependencyTracker,
        ReferencedClassFinder $referencedClassFinder
    ) {
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->initializerExprTypeResolver = $initializerExprTypeResolver;
        $this->fileDependencyTracker = $fileDependencyTracker;
        $this->referencedClassFinder = $referencedClassFinder;
    }

    /**
     * @return array{id: string, nullable: bool}|null the ID of the component and whether the getter returns `null` when
     * the component is missing, or `null` when the method isn't such a getter
     */
    public function resolve(ClassReflection $classReflection, string $methodName, Scope $scope): ?array
    {
        // A method declared through `@method` or `__call()` has no body to read
        if (!$classReflection->hasNativeMethod($methodName)) {
            return null;
        }

        $this->fileDependencyTracker->trackMethod($classReflection, $methodName, $scope);
        $declaringClass = $classReflection->getNativeMethod($methodName)->getDeclaringClass();
        $key = $declaringClass->getName() . '::' . strtolower($methodName);
        if (!array_key_exists($key, $this->resolvedGetters)) {
            $call = $this->classNodeFinder->findSingleReturnExpression($declaringClass, $methodName);
            $this->resolvedGetters[$key] = $this->resolveCall($call, $declaringClass);
            $this->referencedClasses[$key] = $call === null
                ? []
                : $this->referencedClassFinder->find([$call], $declaringClass);
        }

        $this->fileDependencyTracker->trackReferencedClasses($this->referencedClasses[$key], $scope);

        return $this->resolvedGetters[$key];
    }

    /**
     * @param Expr|null $call `null` for a body that does more than return the component, so may return something else
     *
     * @return array{id: string, nullable: bool}|null
     */
    private function resolveCall(?Expr $call, ClassReflection $declaringClass): ?array
    {
        if (!$this->isGetCallOnThis($call)) {
            return null;
        }

        // `get(...)` creates a closure instead of returning the component
        $idArg = $call->args[0] ?? null;
        if (!$idArg instanceof Arg) {
            return null;
        }

        $context = InitializerExprContext::fromClassReflection($declaringClass);
        $id = $this->expressionValueResolver->getSingleInitializerStringValue($idArg->value, $context);
        if ($id === null) {
            return null;
        }

        return [
            'id' => $id,
            'nullable' => $this->canReturnNull($call->args[1] ?? null, $context),
        ];
    }

    /**
     * Whether `get()` returns `null` for a missing component, which it does unless `$throwException` is `true`.
     */
    private function canReturnNull(?Node $throwExceptionArg, InitializerExprContext $context): bool
    {
        if (!$throwExceptionArg instanceof Arg) {
            return false;
        }

        $throwExceptionType = $this->initializerExprTypeResolver->getType(
            $throwExceptionArg->value,
            $context
        );

        return !$throwExceptionType->isTrue()->yes();
    }

    /**
     * @phpstan-assert-if-true MethodCall $expr
     */
    private function isGetCallOnThis(?Expr $expr): bool
    {
        return $expr instanceof MethodCall
            && $this->expressionValueResolver->isThisExpression($expr->var)
            && $expr->name instanceof Identifier
            && $expr->name->toLowerString() === 'get';
    }
}
