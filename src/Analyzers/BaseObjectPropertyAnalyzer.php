<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Type\Type;

/**
 * Looks up the properties of objects, including those that `BaseObject::__get()` and `BaseObject::__set()` provide
 * through getters and setters.
 *
 * @internal
 */
final class BaseObjectPropertyAnalyzer
{
    public function findInstanceProperty(
        ClassReflection $classReflection,
        string $propertyName,
        Scope $scope
    ): ?ExtendedPropertyReflection {
        if ($classReflection->hasInstanceProperty($propertyName)) {
            return $classReflection->getInstanceProperty($propertyName, $scope);
        }

        return null;
    }

    /**
     * Checks whether a config can set the property: whether it's public and writable or has a setter.
     */
    public function hasWritableProperty(
        ClassReflection $classReflection,
        string $propertyName,
        Scope $scope
    ): bool {
        if ($this->findPublicWritableProperty($classReflection, $propertyName, $scope) !== null) {
            return true;
        }

        return $this->hasPropertySetter($classReflection, $propertyName);
    }

    /**
     * Returns the type a config can set the property to, the property's own or that of its setter's parameter, or
     * `null` when there's none.
     */
    public function findWritableType(
        ClassReflection $classReflection,
        string $propertyName,
        Scope $scope
    ): ?Type {
        $instanceProperty = $this->findPublicWritableProperty($classReflection, $propertyName, $scope);
        if ($instanceProperty !== null) {
            return $instanceProperty->getWritableType();
        }

        if (!$this->hasPropertySetter($classReflection, $propertyName)) {
            return null;
        }

        $parameters = ParametersAcceptorSelector::combineAcceptors(
            $classReflection->getMethod($this->getSetterName($propertyName), $scope)->getVariants()
        )->getParameters();

        return $parameters === [] ? null : $parameters[0]->getType();
    }

    public function hasReadableAndWritableProperty(
        ClassReflection $classReflection,
        string $propertyName,
        Scope $scope
    ): bool {
        $instanceProperty = $this->findInstanceProperty($classReflection, $propertyName, $scope);
        if ($instanceProperty !== null && $instanceProperty->isReadable() && $instanceProperty->isWritable()) {
            return true;
        }

        return $this->hasPropertyGetter($classReflection, $propertyName)
            && $this->hasPropertySetter($classReflection, $propertyName);
    }

    /**
     * Checks whether the class has the property or a getter or a setter for it.
     */
    public function hasProperty(ClassReflection $classReflection, string $propertyName): bool
    {
        if ($classReflection->hasInstanceProperty($propertyName)) {
            return true;
        }

        if ($this->hasPropertyGetter($classReflection, $propertyName)) {
            return true;
        }

        return $this->hasPropertySetter($classReflection, $propertyName);
    }

    /**
     * Whether a class of the object natively declares the property, which `property_exists()` finds.
     */
    public function hasDeclaredProperty(Type $objectType, string $propertyName): bool
    {
        foreach ($objectType->getObjectClassReflections() as $classReflection) {
            if ($classReflection->hasNativeProperty($propertyName)) {
                return true;
            }
        }

        return false;
    }

    public function hasNonPublicDeclaredProperty(Type $objectType, string $propertyName): bool
    {
        foreach ($objectType->getObjectClassReflections() as $classReflection) {
            if (!$classReflection->hasNativeProperty($propertyName)) {
                continue;
            }

            if (!$classReflection->getNativeProperty($propertyName)->isPublic()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The type of a property that is read from outside the class, or `null` when it may not exist or can't be read.
     */
    public function findPublicReadableType(Type $objectType, string $propertyName, Scope $scope): ?Type
    {
        if (!$objectType->hasInstanceProperty($propertyName)->yes()) {
            return null;
        }

        $property = $objectType->getInstanceProperty($propertyName, $scope);
        if (!$property->isPublic() || !$property->isReadable()) {
            return null;
        }

        return $property->getReadableType();
    }

    /**
     * Attribute names coming from free-form config (e.g. model `rules()` or
     * `attributeLabels()` keys) may reference relation properties (`user.name`) or
     * arbitrary expressions (`COALESCE(map_id, 0)`) a custom validator interprets on its
     * own, so existence is only checked for names that could plausibly be a property.
     */
    public function isUnknownAttribute(ClassReflection $classReflection, string $attributeName): bool
    {
        if (!$this->isValidPropertyName(trim($attributeName))) {
            return false;
        }

        return !$this->hasProperty($classReflection, $attributeName);
    }

    public function hasPropertySetter(ClassReflection $classReflection, string $propertyName): bool
    {
        return $classReflection->hasMethod($this->getSetterName($propertyName));
    }

    public function hasPropertyGetter(ClassReflection $classReflection, string $propertyName): bool
    {
        return $classReflection->hasMethod($this->getGetterName($propertyName));
    }

    /**
     * Returns the name of the method that Yii calls to read the property, also when it's a relation of a model.
     */
    public function getGetterName(string $propertyName): string
    {
        return 'get' . ucfirst($propertyName);
    }

    private function findPublicWritableProperty(
        ClassReflection $classReflection,
        string $propertyName,
        Scope $scope
    ): ?ExtendedPropertyReflection {
        // `Yii::configure()` assigns from outside the object, where a property that isn't public goes to `__set()`
        $instanceProperty = $this->findInstanceProperty($classReflection, $propertyName, $scope);
        if ($instanceProperty === null || !$instanceProperty->isPublic() || !$instanceProperty->isWritable()) {
            return null;
        }

        return $instanceProperty;
    }

    private function getSetterName(string $propertyName): string
    {
        return 'set' . ucfirst($propertyName);
    }

    private function isValidPropertyName(string $name): bool
    {
        return preg_match('/^[A-Za-z_]\w*$/', $name) === 1;
    }
}
