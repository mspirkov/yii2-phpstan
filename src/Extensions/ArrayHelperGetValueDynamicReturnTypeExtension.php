<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use ArrayAccess;
use Closure;
use MSpirkov\Yii2\PHPStan\Analyzers\ApplicationConfigAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use yii\base\Application;
use yii\base\Model;
use yii\db\BaseActiveRecord;
use yii\helpers\BaseArrayHelper;

/**
 * Follows the lookup order of `BaseArrayHelper::getValue()`. A key that isn't a constant is resolved only when it's an
 * integer, since a string may be a dotted path.
 */
final class ArrayHelperGetValueDynamicReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    /**
     * The methods of `BaseArrayHelper` whose lookup rules are followed, so a subclass mustn't override them.
     */
    private const LOOKUP_METHODS = ['getValue', 'keyExists'];

    /**
     * The `ArrayAccess` methods of models that resolve the elements as properties, and the classes that declare them.
     */
    private const MODEL_ELEMENT_METHODS = [
        'offsetExists' => [Model::class, BaseActiveRecord::class],
        'offsetGet' => [Model::class],
    ];

    private ApplicationConfigAnalyzer $applicationConfigAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ApplicationConfigAnalyzer $applicationConfigAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->applicationConfigAnalyzer = $applicationConfigAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    public function getClass(): string
    {
        return BaseArrayHelper::class;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'getValue';
    }

    public function getTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall $methodCall,
        Scope $scope
    ): ?Type {
        $args = $methodCall->getArgs();
        if (!$this->isPlainArgumentList($args)) {
            return null;
        }

        if (!$this->hasBaseLookupMethods($methodCall, $scope)) {
            return null;
        }

        $arrayType = $scope->getType($args[0]->value);
        $keyType = $scope->getType($args[1]->value);
        $defaultType = isset($args[2]) ? $scope->getType($args[2]->value) : new NullType();
        if ($this->isNever($arrayType) || $this->isNever($keyType)) {
            return null;
        }

        if ($this->expressionTypeAnalyzer->isTypeOf($keyType, Closure::class)) {
            return ParametersAcceptorSelector::selectFromTypes(
                [$arrayType, $defaultType],
                $keyType->getCallableParametersAcceptors($scope),
                false
            )->getReturnType();
        }

        if ($keyType->isArray()->yes()) {
            return $this->resolveKeyPath($arrayType, $keyType, $defaultType, $scope);
        }

        return $this->resolveKey($arrayType, $keyType, $defaultType, $scope);
    }

    /**
     * @param array<Arg> $args
     */
    private function isPlainArgumentList(array $args): bool
    {
        $count = count($args);
        if ($count < 2 || $count > 3) {
            return false;
        }

        foreach ($args as $arg) {
            if ($arg->unpack) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether every class whose methods `getValue()` calls is a subclass of `BaseArrayHelper` that keeps its lookup
     * methods.
     */
    private function hasBaseLookupMethods(StaticCall $methodCall, Scope $scope): bool
    {
        $classReflections = $this->findLookupClasses($methodCall, $scope);
        if ($classReflections === null) {
            return false;
        }

        foreach ($classReflections as $classReflection) {
            // A class in a union of class-strings may have `getValue()` only through `@method` or `__callStatic()`
            if (!$this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, BaseArrayHelper::class)) {
                return false;
            }

            foreach (self::LOOKUP_METHODS as $methodName) {
                $declaringClass = $classReflection->getNativeMethod($methodName)->getDeclaringClass();
                if ($declaringClass->getName() !== BaseArrayHelper::class) {
                    return false;
                }
            }
        }

        return $classReflections !== [];
    }

    /**
     * The classes whose methods `getValue()` calls through late static binding, or `null` when one of them may be any
     * subclass of a class that isn't final. `self`, `parent` and `static` forward the class of the scope.
     *
     * @return list<ClassReflection>|null
     */
    private function findLookupClasses(StaticCall $methodCall, Scope $scope): ?array
    {
        $class = $methodCall->class;
        if (!$class instanceof Name) {
            $classReflections = $scope->getType($class)->getObjectTypeOrClassStringObjectType()->getObjectClassReflections();

            return $this->areFinal($classReflections) ? $classReflections : null;
        }

        $classReflections = (new ObjectType($scope->resolveName($class)))->getObjectClassReflections();
        if (!$class->isSpecialClassName()) {
            return $classReflections;
        }

        $scopeClassReflection = $scope->getClassReflection();
        if ($scopeClassReflection === null || !$scopeClassReflection->isFinalByKeyword()) {
            return null;
        }

        $classReflections[] = $scopeClassReflection;

        return $classReflections;
    }

    /**
     * @param list<ClassReflection> $classReflections
     */
    private function areFinal(array $classReflections): bool
    {
        foreach ($classReflections as $classReflection) {
            if (!$classReflection->isFinalByKeyword()) {
                return false;
            }
        }

        return true;
    }

    private function resolveKeyPath(Type $arrayType, Type $keyType, Type $defaultType, Scope $scope): ?Type
    {
        $keyArrays = $keyType->getConstantArrays();
        if (count($keyArrays) !== 1) {
            return null;
        }

        $keyArray = $keyArrays[0];
        if (!$keyArray->isList()->yes() || $keyArray->getOptionalKeys() !== [] || $keyArray->isUnsealed()->yes()) {
            return null;
        }

        $keyParts = $keyArray->getValueTypes();
        $lastKeyPart = array_pop($keyParts);
        if ($lastKeyPart === null) {
            return null;
        }

        // The lookups before the last key don't pass the default value on
        $type = $arrayType;
        foreach ($keyParts as $keyPart) {
            $type = $this->resolveKey($type, $keyPart, new NullType(), $scope);
            if ($type === null) {
                return null;
            }
        }

        return $this->resolveKey($type, $lastKeyPart, $defaultType, $scope);
    }

    private function resolveKey(Type $arrayType, Type $keyType, Type $defaultType, Scope $scope): ?Type
    {
        $keys = $keyType->getConstantScalarValues();
        if ($keys === []) {
            return $this->resolveNonConstantKey($arrayType, $keyType, $defaultType);
        }

        $types = [];
        foreach ($keys as $key) {
            if (!is_int($key) && !is_string($key)) {
                return null;
            }

            $type = $this->resolveConstantKey($arrayType, $key, $defaultType, $scope, false);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return TypeCombinator::union(...$types);
    }

    private function resolveNonConstantKey(Type $arrayType, Type $keyType, Type $defaultType): ?Type
    {
        if (!$keyType->isInteger()->yes()) {
            return null;
        }

        $types = [$defaultType];
        foreach ($this->getArrayMemberTypes($arrayType) as $memberType) {
            $types[] = $memberType->getIterableValueType();
        }

        foreach ($this->getNonArrayMemberTypes($arrayType) as $memberType) {
            if (!$this->hasNoElements($memberType)) {
                return null;
            }
        }

        return TypeCombinator::union(...$types);
    }

    /**
     * @param int|string $key
     * @param bool $isLastPathPart Whether the key is the part after the last dot of a dotted path. Such a part is
     *     looked up among the elements of `ArrayAccess` before the properties.
     */
    private function resolveConstantKey(
        Type $arrayType,
        $key,
        Type $defaultType,
        Scope $scope,
        bool $isLastPathPart
    ): ?Type {
        $arrayElementType = $this->resolveArrayElements($arrayType, $key, $defaultType, $scope);
        if ($arrayElementType === null) {
            return null;
        }

        $types = [$arrayElementType];
        foreach ($this->getNonArrayMemberTypes($arrayType) as $memberType) {
            $type = $this->resolveConstantKeyOfNonArray($memberType, (string) $key, $defaultType, $scope, $isLastPathPart);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return TypeCombinator::union(...$types);
    }

    private function resolveConstantKeyOfNonArray(
        Type $memberType,
        string $key,
        Type $defaultType,
        Scope $scope,
        bool $isLastPathPart
    ): ?Type {
        if ($this->hasNoElements($memberType)) {
            return $this->resolveDottedPath($memberType, $key, $defaultType, $scope);
        }

        if (!$memberType->isObject()->yes()) {
            return null;
        }

        return $isLastPathPart
            ? $this->resolveObjectElement($memberType, $key, $scope)
            : $this->resolveObjectKey($memberType, $key, $defaultType, $scope);
    }

    /**
     * Resolves the key in the arrays of a union. When they all have the element, e.g. after `isset()`, they're asked as
     * a whole, since the arrays of a union lose what's known about their keys.
     *
     * @param int|string $key
     */
    private function resolveArrayElements(Type $type, $key, Type $defaultType, Scope $scope): ?Type
    {
        $arrayType = TypeCombinator::intersect($type, $this->createArrayType());
        $offsetType = $this->createOffsetType($key);
        if ($arrayType->hasOffsetValueType($offsetType)->yes()) {
            return $arrayType->getOffsetValueType($offsetType);
        }

        $types = [];
        foreach ($arrayType->getArrays() as $memberType) {
            $memberElementType = $this->resolveArrayElement($memberType, $key, $defaultType, $scope);
            if ($memberElementType === null) {
                return null;
            }

            $types[] = $memberElementType;
        }

        return TypeCombinator::union(...$types);
    }

    /**
     * @param int|string $key
     */
    private function resolveArrayElement(Type $arrayType, $key, Type $defaultType, Scope $scope): ?Type
    {
        $offsetType = $this->createOffsetType($key);
        $hasOffset = $arrayType->hasOffsetValueType($offsetType);
        if ($hasOffset->yes()) {
            return $arrayType->getOffsetValueType($offsetType);
        }

        // A key without the element is looked up as a dotted path
        $pathType = $this->resolveDottedPath($arrayType, (string) $key, $defaultType, $scope);
        if ($pathType === null || $hasOffset->no()) {
            return $pathType;
        }

        return TypeCombinator::union($arrayType->getOffsetValueType($offsetType), $pathType);
    }

    /**
     * Looks up a whole key: a declared property first, then the elements of `ArrayAccess`, then a dotted path.
     */
    private function resolveObjectKey(Type $objectType, string $key, Type $defaultType, Scope $scope): ?Type
    {
        if ($this->isDeclaredProperty($objectType, $key)) {
            return $this->resolveProperty($objectType, $key, $scope);
        }

        if (strpos($key, '.') === false) {
            return $this->resolveObjectElement($objectType, $key, $scope);
        }

        if (!$this->hasPropertiesAsElements($objectType)) {
            return null;
        }

        return $this->resolveDottedPath($objectType, $key, $defaultType, $scope);
    }

    /**
     * Looks up a key without a dot among the elements of `ArrayAccess`, then among the properties.
     */
    private function resolveObjectElement(Type $objectType, string $name, Scope $scope): ?Type
    {
        if (!$this->hasPropertiesAsElements($objectType)) {
            return null;
        }

        return $this->resolveProperty($objectType, $name, $scope);
    }

    private function resolveProperty(Type $objectType, string $name, Scope $scope): ?Type
    {
        $configuredType = $this->resolveConfiguredApplicationProperty($objectType, $name, $scope);
        if ($configuredType !== null) {
            return $configuredType;
        }

        if ($this->hasNonPublicDeclaredProperty($objectType, $name)) {
            return null;
        }

        if (!$objectType->hasInstanceProperty($name)->yes()) {
            return null;
        }

        // `getValue()` reads the property from outside the class
        $property = $objectType->getInstanceProperty($name, $scope);
        if (!$property->isPublic() || !$property->isReadable()) {
            return null;
        }

        return $property->getReadableType();
    }

    /**
     * Resolves `params` or a component of an application from the config. A property that the application class
     * declares is read instead of a component, while `params` is set from the config.
     */
    private function resolveConfiguredApplicationProperty(Type $objectType, string $name, Scope $scope): ?Type
    {
        if (!$this->expressionTypeAnalyzer->isTypeOf($objectType, Application::class)) {
            return null;
        }

        if ($name !== 'params' && $this->isDeclaredProperty($objectType, $name)) {
            return null;
        }

        $type = $this->applicationConfigAnalyzer->resolveApplicationPropertyType($name, $scope);
        if ($type === null) {
            return null;
        }

        return $this->applicationConfigAnalyzer->narrowToDeclaredPropertyType($type, $objectType, $name, $scope);
    }

    /**
     * Whether the elements of the object are its properties: those of a model are, unless it overrides how they're
     * looked up, other `ArrayAccess` objects may have elements that differ from them. A subclass of a class that doesn't
     * implement `ArrayAccess` is taken not to implement it either, while an object without a class, like an object
     * shape, may be any object.
     */
    private function hasPropertiesAsElements(Type $objectType): bool
    {
        if ($this->expressionTypeAnalyzer->isTypeOf($objectType, Model::class)) {
            return $this->keepsModelElementMethods($objectType);
        }

        if ($objectType->getObjectClassReflections() === []) {
            return false;
        }

        return !$this->expressionTypeAnalyzer->isTypeAnyOf($objectType, [ArrayAccess::class]);
    }

    private function keepsModelElementMethods(Type $objectType): bool
    {
        foreach ($objectType->getObjectClassReflections() as $classReflection) {
            if (!$this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, Model::class)) {
                continue;
            }

            foreach (self::MODEL_ELEMENT_METHODS as $methodName => $declaringClasses) {
                $declaringClass = $classReflection->getNativeMethod($methodName)->getDeclaringClass();
                if (!in_array($declaringClass->getName(), $declaringClasses, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * A declared property that isn't public is read through `__get()` from outside the class, but directly by
     * `offsetGet()` of a model, so its type depends on how it's looked up.
     */
    private function hasNonPublicDeclaredProperty(Type $objectType, string $name): bool
    {
        foreach ($objectType->getObjectClassReflections() as $classReflection) {
            if (!$classReflection->hasNativeProperty($name)) {
                continue;
            }

            if (!$classReflection->getNativeProperty($name)->isPublic()) {
                return true;
            }
        }

        return false;
    }

    private function isDeclaredProperty(Type $objectType, string $name): bool
    {
        foreach ($objectType->getObjectClassReflections() as $classReflection) {
            if ($classReflection->hasNativeProperty($name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Looks up the part before the last dot as a whole key with the default value, and the last part in what it
     * resolves to.
     */
    private function resolveDottedPath(Type $arrayType, string $key, Type $defaultType, Scope $scope): ?Type
    {
        $position = strrpos($key, '.');
        if ($position === false) {
            return $defaultType;
        }

        $parentType = $this->resolveConstantKey($arrayType, substr($key, 0, $position) . '', $defaultType, $scope, false);
        if ($parentType === null) {
            return null;
        }

        return $this->resolveConstantKey($parentType, substr($key, $position + 1) . '', $defaultType, $scope, true);
    }

    /**
     * The arrays of a union. Unlike `TypeUtils::flattenTypes()`, this keeps an array shape with optional keys whole
     * rather than expanding it into the arrays of each combination of its keys.
     *
     * @return list<Type>
     */
    private function getArrayMemberTypes(Type $type): array
    {
        return TypeCombinator::intersect($type, $this->createArrayType())->getArrays();
    }

    /**
     * The members of a union other than arrays.
     *
     * @return list<Type>
     */
    private function getNonArrayMemberTypes(Type $type): array
    {
        $nonArrayType = TypeCombinator::remove($type, $this->createArrayType());

        return array_values(array_filter(
            TypeUtils::flattenTypes($nonArrayType),
            fn(Type $memberType): bool => !$this->isNever($memberType)
        ));
    }

    /**
     * `null` and scalars have no elements: a key resolves to the default value, and a dotted path continues in it.
     */
    private function hasNoElements(Type $type): bool
    {
        if ($type->isNull()->yes()) {
            return true;
        }

        return $type->isScalar()->yes();
    }

    /**
     * @param int|string $key
     */
    private function createOffsetType($key): Type
    {
        return (is_int($key) ? new ConstantIntegerType($key) : new ConstantStringType($key))->toArrayKey();
    }

    private function createArrayType(): Type
    {
        return new ArrayType(new MixedType(), new MixedType());
    }

    private function isNever(Type $type): bool
    {
        return (new NeverType())->isSuperTypeOf($type)->yes();
    }
}
