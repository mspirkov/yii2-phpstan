<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Checks whether expressions, types and classes are of a class, and resolves the class of an object definition like
 * the ones `Yii::createObject()` takes.
 *
 * @internal
 */
final class ExpressionTypeAnalyzer
{
    private ReflectionProvider $reflectionProvider;

    public function __construct(ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;
    }

    /**
     * @phpstan-assert-if-true class-string $className
     */
    public function hasClass(string $className): bool
    {
        return $this->reflectionProvider->hasClass($className);
    }

    public function isCallableArray(Array_ $array, Scope $scope): bool
    {
        return $scope->getType($array)->isCallable()->yes();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $parentClass
     *
     * @phpstan-assert-if-true class-string<T> $className
     */
    public function isClassNameOf(string $className, string $parentClass): bool
    {
        if (!$this->hasClass($className)) {
            return false;
        }

        return $this->isClassReflectionOf($this->reflectionProvider->getClass($className), $parentClass);
    }

    /**
     * Checks whether the class is `$parentClass` or a subclass of it.
     *
     * @param class-string $parentClass
     */
    public function isClassReflectionOf(?ClassReflection $classReflection, string $parentClass): bool
    {
        return $classReflection !== null
            && ($classReflection->is($parentClass) || $classReflection->isSubclassOf($parentClass));
    }

    /**
     * Whether the class has the methods of the parent class: it is the parent class or a subclass of it that doesn't
     * override them, e.g. for a helper whose methods call each other through `static::`.
     *
     * @param class-string $parentClass
     * @param list<string> $methodNames
     */
    public function hasMethodsOf(ClassReflection $classReflection, string $parentClass, array $methodNames): bool
    {
        if (!$this->isClassReflectionOf($classReflection, $parentClass)) {
            return false;
        }

        foreach ($methodNames as $methodName) {
            $declaringClass = $classReflection->getNativeMethod($methodName)->getDeclaringClass();
            if ($declaringClass->getName() !== $parentClass) {
                return false;
            }
        }

        return true;
    }

    /**
     * Returns the class in which PHP looks for a method called on `$this`: the private method of the class with the
     * calling code is called even when a subclass has one of that name.
     */
    public function resolveThisMethodClass(
        string $methodName,
        ClassReflection $declaringClass,
        ClassReflection $calledClass
    ): ClassReflection {
        if (!$declaringClass->hasNativeMethod($methodName)) {
            return $calledClass;
        }

        $method = $declaringClass->getNativeMethod($methodName);
        $isOwnMethod = $method->getDeclaringClass()->getName() === $declaringClass->getName();

        return $method->isPrivate() && $isOwnMethod ? $declaringClass : $calledClass;
    }

    /**
     * Whether the classes are declared with the `final` keyword. A class marked `@final` may still have subclasses.
     *
     * @param list<ClassReflection> $classReflections
     */
    public function areFinal(array $classReflections): bool
    {
        foreach ($classReflections as $classReflection) {
            if (!$classReflection->isFinalByKeyword()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param class-string $className
     */
    public function isDefinitelyNotArrayOrObjectOf(Expr $expr, Scope $scope, string $className): bool
    {
        $type = $scope->getType($expr);
        if (!$type->isArray()->no()) {
            return false;
        }

        return (new ObjectType($className))->isSuperTypeOf($type)->no();
    }

    public function isDefinitelyNotString(Expr $expr, Scope $scope): bool
    {
        return $scope->getType($expr)->isString()->no();
    }

    public function isDefinitelyNotStringOrArrayOfStrings(Expr $expr, Scope $scope): bool
    {
        $type = $scope->getType($expr);
        if ($type->isArray()->yes()) {
            return $type->getIterableValueType()->isString()->no();
        }

        return $type->isString()->no();
    }

    /**
     * Checks whether the expression is always an instance of the class.
     *
     * @param class-string $className
     */
    public function isObjectOf(Expr $expr, Scope $scope, string $className): bool
    {
        return $this->isTypeOf($scope->getType($expr), $className);
    }

    /**
     * Checks whether the type is always an instance of the class.
     *
     * @param class-string $className
     */
    public function isTypeOf(Type $type, string $className): bool
    {
        return (new ObjectType($className))->isSuperTypeOf($type)->yes();
    }

    /**
     * Whether the type has no values, e.g. an intersection of types that contradict each other.
     */
    public function isNever(Type $type): bool
    {
        return (new NeverType())->isSuperTypeOf($type)->yes();
    }

    /**
     * Narrows the type to its intersection with another one, or keeps it when the two contradict each other, so that
     * the narrowing never leaves a type without values.
     */
    public function narrowIfCompatible(Type $type, Type $narrowingType): Type
    {
        $narrowedType = TypeCombinator::intersect($type, $narrowingType);

        return $this->isNever($narrowedType) ? $type : $narrowedType;
    }

    /**
     * Returns the class of the expression's type that is `$parentClass` or a subclass of it, or `null` when the type
     * has none or several such classes.
     *
     * @param class-string $parentClass
     */
    public function getSingleClassReflectionOf(Expr $expr, Scope $scope, string $parentClass): ?ClassReflection
    {
        return $this->getSingleClassReflectionOfType($scope->getType($expr), $parentClass);
    }

    /**
     * Returns the same as `getSingleClassReflectionOf()` for a type.
     *
     * @param class-string $parentClass
     */
    public function getSingleClassReflectionOfType(Type $type, string $parentClass): ?ClassReflection
    {
        $classReflections = [];

        foreach ($type->getObjectClassReflections() as $classReflection) {
            if ($this->isClassReflectionOf($classReflection, $parentClass)) {
                $classReflections[$classReflection->getName()] = $classReflection;
            }
        }

        if (count($classReflections) !== 1) {
            return null;
        }

        return array_values($classReflections)[0];
    }

    /**
     * Returns the type of the object that `Yii::createObject()` creates from a definition of the type: a class name, an
     * object or a config array. Returns `null` when it isn't always an instance of `$parentClass`.
     *
     * @param class-string $parentClass
     */
    public function resolveYiiCreateObjectType(Type $definitionType, string $parentClass): ?Type
    {
        $objectType = $definitionType->isArray()->yes()
            ? $this->getConfigClassType($definitionType)->getClassStringObjectType()
            : $definitionType->getObjectTypeOrClassStringObjectType();

        return (new ObjectType($parentClass))->isSuperTypeOf($objectType)->yes() ? $objectType : null;
    }

    /**
     * Checks whether the method of the type comes from one of the classes or a subclass of one. Only the classes of the
     * type that have the method count, so `redirect()` of `yii\console\Controller|yii\web\Controller|null` comes from
     * `yii\web\Controller`.
     *
     * @param list<class-string> $classNames
     */
    public function isMethodOfAnyOf(Type $type, string $methodName, array $classNames): bool
    {
        // A union gives no classes when a member isn't an object, like `null`
        $objectType = TypeCombinator::intersect($type, new ObjectWithoutClassType());

        $hasMethod = false;
        foreach ($objectType->getObjectClassReflections() as $classReflection) {
            if (!$classReflection->hasMethod($methodName)) {
                continue;
            }

            if (!$this->isTypeAnyOf(new ObjectType($classReflection->getName(), null, $classReflection), $classNames)) {
                return false;
            }

            $hasMethod = true;
        }

        return $hasMethod;
    }

    /**
     * Checks whether a class of the type is one of the classes or a subclass of one.
     *
     * @param list<class-string> $classNames
     */
    public function isTypeAnyOf(Type $type, array $classNames): bool
    {
        foreach ($type->getObjectClassReflections() as $classReflection) {
            foreach ($classNames as $className) {
                if ($this->isClassReflectionOf($classReflection, $className) || $classReflection->implementsInterface($className)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * `__class` takes precedence over `class`, as in `Yii::createObject()`. An unsealed array shape, e.g.
     * `array{class: class-string<Foo>, ...}`, is taken to have only the keys it lists, so that `__class` among its other
     * keys doesn't hide `class`.
     */
    private function getConfigClassType(Type $configType): Type
    {
        $configType = $this->limitToListedKeys($configType);
        foreach (['__class', 'class'] as $key) {
            $keyType = new ConstantStringType($key);
            $hasKey = $configType->hasOffsetValueType($keyType);

            // A key that may be missing, e.g. an optional `__class` over `class`, leaves the class unknown
            if (!$hasKey->no()) {
                return $hasKey->yes() ? $configType->getOffsetValueType($keyType) : new MixedType();
            }
        }

        return new MixedType();
    }

    private function limitToListedKeys(Type $type): Type
    {
        if (!$type->isConstantArray()->yes()) {
            return $type;
        }

        $types = [];
        foreach ($type->getConstantArrays() as $constantArray) {
            $builder = ConstantArrayTypeBuilder::createEmpty();
            $valueTypes = $constantArray->getValueTypes();
            foreach ($constantArray->getKeyTypes() as $i => $keyType) {
                $builder->setOffsetValueType($keyType, $valueTypes[$i], $constantArray->isOptionalKey($i));
            }

            $types[] = $builder->getArray();
        }

        return TypeCombinator::union(...$types);
    }
}
