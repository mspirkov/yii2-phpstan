<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\ArrayHelperAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\MethodReturnExpressionFinder;
use MSpirkov\Yii2\PHPStan\Finders\ReferencedClassFinder;
use MSpirkov\Yii2\PHPStan\Trackers\FileDependencyTracker;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Reflection\InitializerExprTypeResolver;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use yii\helpers\BaseArrayHelper;
use yii\helpers\ReplaceArrayValue;
use yii\helpers\UnsetArrayValue;

/**
 * Resolves the arrays a config method like `actions()` or `behaviors()` returns: those its return type declares when
 * it's made of array shapes, otherwise those read from its declaration: array literals with constant keys, spreads,
 * `parent::<method>()`, `+`, `array_merge()` and `ArrayHelper::merge()`. The values read from the declaration are
 * typed as constant expressions, so a value that isn't one, e.g. a closure, is `mixed`.
 *
 * @phpstan-type ConfigArray array<array-key, Type>
 *
 * @internal
 */
final class ConfigMethodArrayResolver
{
    private ClassNodeFinder $classNodeFinder;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private InitializerExprTypeResolver $initializerExprTypeResolver;

    private FileDependencyTracker $fileDependencyTracker;

    private ReferencedClassFinder $referencedClassFinder;

    private ReflectionProvider $reflectionProvider;

    private MethodReturnExpressionFinder $returnExpressionFinder;

    /** @var array<string, list<ConfigArray>|null> by declaring class and method */
    private array $resolvedArrays = [];

    /** @var array<string, array<string, string>> the classes that the declarations refer to, by the same keys */
    private array $referencedClasses = [];

    public function __construct(
        ClassNodeFinder $classNodeFinder,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        InitializerExprTypeResolver $initializerExprTypeResolver,
        FileDependencyTracker $fileDependencyTracker,
        ReferencedClassFinder $referencedClassFinder,
        ReflectionProvider $reflectionProvider,
        MethodReturnExpressionFinder $returnExpressionFinder
    ) {
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->initializerExprTypeResolver = $initializerExprTypeResolver;
        $this->fileDependencyTracker = $fileDependencyTracker;
        $this->referencedClassFinder = $referencedClassFinder;
        $this->reflectionProvider = $reflectionProvider;
        $this->returnExpressionFinder = $returnExpressionFinder;
    }

    /**
     * @return list<ConfigArray>|null one array of value types by key for each array the method can return, `null` when
     * one of them can't be resolved statically
     */
    public function resolve(ClassReflection $classReflection, string $methodName, Scope $scope): ?array
    {
        $this->fileDependencyTracker->trackMethodWithParents($classReflection, $methodName, $scope);
        $arrays = $this->resolveMethod($classReflection, $methodName);
        $key = $this->getKey($classReflection, $methodName);
        $this->fileDependencyTracker->trackReferencedClasses($this->referencedClasses[$key], $scope);

        return $arrays;
    }

    /**
     * @return list<ConfigArray>|null
     */
    private function resolveMethod(ClassReflection $classReflection, string $methodName): ?array
    {
        $key = $this->getKey($classReflection, $methodName);
        if (!array_key_exists($key, $this->resolvedArrays)) {
            $declaringClass = $classReflection->getNativeMethod($methodName)->getDeclaringClass();
            $this->referencedClasses[$key] = [];
            $this->resolvedArrays[$key] = $this->resolveDeclaration($declaringClass, $methodName);
        }

        return $this->resolvedArrays[$key];
    }

    private function getKey(ClassReflection $classReflection, string $methodName): string
    {
        $declaringClass = $classReflection->getNativeMethod($methodName)->getDeclaringClass();

        return $declaringClass->getName() . '::' . strtolower($methodName);
    }

    /**
     * @return list<ConfigArray>|null
     */
    private function resolveDeclaration(ClassReflection $declaringClass, string $methodName): ?array
    {
        $returnType = $declaringClass->getNativeMethod($methodName)->getOnlyVariant()->getReturnType();
        if ($returnType->isConstantArray()->yes()) {
            return $this->resolveArrayShapes($returnType);
        }

        $method = $this->classNodeFinder->findMethod($declaringClass, $methodName);
        if ($method === null) {
            return null;
        }

        $exprs = $this->returnExpressionFinder->find($method->stmts ?? []);
        $key = $this->getKey($declaringClass, $methodName);
        $this->referencedClasses[$key] = $this->referencedClassFinder->find($exprs, $declaringClass);

        $arrays = [];
        foreach ($exprs as $expr) {
            $exprArrays = $this->resolveExpression($expr, $declaringClass, $methodName);
            if ($exprArrays === null) {
                return null;
            }

            $arrays = array_merge($arrays, $exprArrays);
        }

        return $arrays;
    }

    /**
     * @return list<ConfigArray>|null
     */
    private function resolveParentMethod(
        ClassReflection $ownerClass,
        ClassReflection $parentClass,
        string $methodName
    ): ?array {
        $arrays = $this->resolveMethod($parentClass, $methodName);

        // The result of the class is made of the parent's one, so it depends on the same classes
        $key = $this->getKey($ownerClass, $methodName);
        $this->referencedClasses[$key] = array_merge(
            $this->referencedClasses[$key],
            $this->referencedClasses[$this->getKey($parentClass, $methodName)]
        );

        return $arrays;
    }

    /**
     * An optional key is kept, since the method may return it.
     *
     * @return list<ConfigArray>|null `null` when a shape may have keys other than those it lists
     */
    private function resolveArrayShapes(Type $type): ?array
    {
        $arrays = [];
        foreach ($type->getConstantArrays() as $constantArray) {
            if ($constantArray->isUnsealed()->yes()) {
                return null;
            }

            $arrays[] = $this->toArray($constantArray);
        }

        return $arrays;
    }

    /**
     * @return list<ConfigArray>|null
     */
    private function resolveExpression(Expr $expr, ClassReflection $ownerClass, string $methodName): ?array
    {
        if ($expr instanceof Array_) {
            return $this->resolveArray($expr, $ownerClass, $methodName);
        }

        if ($this->isParentCall($expr, $methodName)) {
            $parentClass = $ownerClass->getParentClass();

            return $parentClass === null ? null : $this->resolveParentMethod($ownerClass, $parentClass, $methodName);
        }

        if ($expr instanceof Plus) {
            return $this->combine(
                $this->resolveExpression($expr->left, $ownerClass, $methodName),
                $this->resolveExpression($expr->right, $ownerClass, $methodName),
                static fn(array $left, array $right): array => $left + $right
            );
        }

        if ($this->isArrayHelperMerge($expr)) {
            return $this->resolveArrayHelperMerge($expr, $ownerClass, $methodName);
        }

        if (!$expr instanceof FuncCall || !$this->expressionValueResolver->isFunctionCallNamed($expr, 'array_merge')) {
            return null;
        }

        $arrays = [[]];
        foreach ($expr->args as $arg) {
            $arrays = $this->combine(
                $arrays,
                $this->resolveArgument($arg, $ownerClass, $methodName),
                static fn(array $merged, array $array): array => array_merge($merged, $array)
            );
        }

        return $arrays;
    }

    /**
     * @return list<ConfigArray>|null
     */
    private function resolveArrayHelperMerge(StaticCall $call, ClassReflection $ownerClass, string $methodName): ?array
    {
        $arrays = $this->resolveArgument($call->args[0] ?? null, $ownerClass, $methodName);
        foreach (array_slice($call->args, 1) as $arg) {
            $arrays = $this->combine(
                $arrays,
                $this->resolveArgument($arg, $ownerClass, $methodName),
                fn(array $merged, array $array): array => $this->mergeRecursively($merged, $array)
            );
        }

        return $arrays;
    }

    /**
     * @return list<ConfigArray>|null
     */
    private function resolveArgument(?Node $arg, ClassReflection $ownerClass, string $methodName): ?array
    {
        return $arg instanceof Arg && !$arg->unpack
            ? $this->resolveExpression($arg->value, $ownerClass, $methodName)
            : null;
    }

    /**
     * @return list<ConfigArray>|null
     */
    private function resolveArray(Array_ $array, ClassReflection $ownerClass, string $methodName): ?array
    {
        $context = InitializerExprContext::fromClassReflection($ownerClass);
        $arrays = [[]];
        foreach ($array->items as $item) {
            $arrays = $item->unpack
                ? $this->combine(
                    $arrays,
                    $this->resolveExpression($item->value, $ownerClass, $methodName),
                    static fn(array $resolved, array $spread): array => self::spread($resolved, $spread)
                )
                : $this->addItem($arrays, $item, $context);

            if ($arrays === null) {
                return null;
            }
        }

        return $arrays;
    }

    /**
     * @param list<ConfigArray> $arrays
     *
     * @return list<ConfigArray>|null
     */
    private function addItem(array $arrays, ArrayItem $item, InitializerExprContext $context): ?array
    {
        $valueType = $this->initializerExprTypeResolver->getType($item->value, $context);
        if ($item->key === null) {
            return array_map(
                static function (array $array) use ($valueType): array {
                    $array[] = $valueType;

                    return $array;
                },
                $arrays
            );
        }

        $keys = $this->initializerExprTypeResolver->getType($item->key, $context)->getConstantScalarValues();
        if (count($keys) !== 1) {
            return null;
        }

        $key = $keys[0];
        if (!is_int($key) && !is_string($key)) {
            return null;
        }

        return array_map(
            static function (array $array) use ($key, $valueType): array {
                $array[$key] = $valueType;

                return $array;
            },
            $arrays
        );
    }

    /**
     * Merges each array of the left operand with each array of the right one.
     *
     * @param list<ConfigArray>|null $left
     * @param list<ConfigArray>|null $right
     * @param callable(ConfigArray, ConfigArray): ConfigArray $merge
     *
     * @return list<ConfigArray>|null
     */
    private function combine(?array $left, ?array $right, callable $merge): ?array
    {
        if ($left === null || $right === null) {
            return null;
        }

        $arrays = [];
        foreach ($left as $leftArray) {
            foreach ($right as $rightArray) {
                $arrays[] = $merge($leftArray, $rightArray);
            }
        }

        return $arrays;
    }

    /**
     * Whether the call is `merge()` of `BaseArrayHelper` or of a subclass that keeps it: it merges nested arrays through
     * `static::merge()`, so an override changes the result.
     *
     * @phpstan-assert-if-true StaticCall $expr
     */
    private function isArrayHelperMerge(Expr $expr): bool
    {
        if (!$expr instanceof StaticCall || !$expr->name instanceof Identifier) {
            return false;
        }

        if ($expr->name->toLowerString() !== strtolower(ArrayHelperAnalyzer::METHOD_MERGE)) {
            return false;
        }

        // The parser has resolved the name, so it's fully qualified
        $className = $expr->class instanceof Name ? $expr->class->toString() : null;
        if ($className === null || !$this->expressionTypeAnalyzer->hasClass($className)) {
            return false;
        }

        $classReflection = $this->reflectionProvider->getClass($className);

        return $this->expressionTypeAnalyzer->hasMethodsOf(
            $classReflection,
            BaseArrayHelper::class,
            [ArrayHelperAnalyzer::METHOD_MERGE]
        );
    }

    /**
     * Follows `BaseArrayHelper::merge()`.
     *
     * @param ConfigArray $array
     * @param ConfigArray $override
     *
     * @return ConfigArray
     */
    private function mergeRecursively(array $array, array $override): array
    {
        foreach ($override as $key => $type) {
            if ($this->expressionTypeAnalyzer->isTypeOf($type, UnsetArrayValue::class)) {
                unset($array[$key]);

                continue;
            }

            // The replacing value is an argument of the constructor, which the type of the object doesn't keep
            if ($this->expressionTypeAnalyzer->isTypeOf($type, ReplaceArrayValue::class)) {
                $array[$key] = new MixedType();

                continue;
            }

            if (is_int($key) && array_key_exists($key, $array)) {
                $array[] = $type;

                continue;
            }

            $array[$key] = array_key_exists($key, $array) ? $this->mergeValues($array[$key], $type) : $type;
        }

        return $array;
    }

    /**
     * Merges two values under the same key the way `BaseArrayHelper::merge()` does, or gives `mixed` when the result
     * can't be told.
     */
    private function mergeValues(Type $value, Type $override): Type
    {
        if ($value->isArray()->no() || $override->isArray()->no()) {
            return $override;
        }

        $array = $this->toConfigArray($value);
        $overrideArray = $this->toConfigArray($override);
        if ($array === null || $overrideArray === null) {
            return new MixedType();
        }

        $builder = ConstantArrayTypeBuilder::createEmpty();
        foreach ($this->mergeRecursively($array, $overrideArray) as $key => $type) {
            $builder->setOffsetValueType(
                is_int($key) ? new ConstantIntegerType($key) : new ConstantStringType($key),
                $type
            );
        }

        return $builder->getArray();
    }

    private function isParentCall(Expr $expr, string $methodName): bool
    {
        return $expr instanceof StaticCall
            && $expr->class instanceof Name
            && $expr->class->toLowerString() === 'parent'
            && $expr->name instanceof Identifier
            && $expr->name->toLowerString() === strtolower($methodName);
    }

    /**
     * @return ConfigArray|null `null` unless the type is a single array shape that has no optional or extra keys
     */
    private function toConfigArray(Type $type): ?array
    {
        $constantArrays = $type->getConstantArrays();
        if (count($constantArrays) !== 1) {
            return null;
        }

        $constantArray = $constantArrays[0];
        if ($constantArray->getOptionalKeys() !== [] || $constantArray->isUnsealed()->yes()) {
            return null;
        }

        return $this->toArray($constantArray);
    }

    /**
     * @return ConfigArray
     */
    private function toArray(ConstantArrayType $constantArray): array
    {
        $valueTypes = $constantArray->getValueTypes();
        $array = [];
        foreach ($constantArray->getKeyTypes() as $i => $keyType) {
            $array[$keyType->getValue()] = $valueTypes[$i];
        }

        return $array;
    }

    /**
     * Unpacking into an array literal appends integer keys and overwrites string keys.
     *
     * @param ConfigArray $array
     * @param ConfigArray $spread
     *
     * @return ConfigArray
     */
    private static function spread(array $array, array $spread): array
    {
        foreach ($spread as $key => $value) {
            if (is_int($key)) {
                $array[] = $value;

                continue;
            }

            $array[$key] = $value;
        }

        return $array;
    }
}
