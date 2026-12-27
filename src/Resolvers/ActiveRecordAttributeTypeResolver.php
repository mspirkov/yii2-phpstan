<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectPropertyAnalyzer;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\Tag\PropertyTag;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Resolves the type of an attribute that an ActiveRecord class declares in a `@property` or `@property-read` tag,
 * telling it apart from the other properties in such tags, e.g. relations.
 *
 * @internal
 */
final class ActiveRecordAttributeTypeResolver
{
    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    public function __construct(BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer)
    {
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
    }

    /**
     * Returns the declared type of the attribute, or `null` when no tag of the class or its ancestors declares it.
     */
    public function findType(ClassReflection $modelClass, string $name, Scope $scope): ?Type
    {
        // A property of a `@mixin` class, e.g. of a behavior, has no tag here and isn't an attribute
        $tag = $this->findPropertyTag($modelClass, $name);
        if ($tag === null) {
            return null;
        }

        // A property that the class itself declares isn't an attribute
        $modelType = new ObjectType($modelClass->getName());
        if ($this->baseObjectPropertyAnalyzer->hasDeclaredProperty($modelType, $name)) {
            return null;
        }

        $type = $this->baseObjectPropertyAnalyzer->findPublicReadableType($modelType, $name, $scope);
        if ($type === null || $this->isAccessorProperty($modelClass, $name, $type, $tag->isWritable())) {
            return null;
        }

        return $type;
    }

    /**
     * Returns the tag of the closest class that declares the property.
     */
    private function findPropertyTag(ClassReflection $modelClass, string $name): ?PropertyTag
    {
        foreach ($modelClass->getAncestors() as $class) {
            $tags = $class->getPropertyTags();
            if (isset($tags[$name])) {
                return $tags[$name];
            }
        }

        return null;
    }

    /**
     * Whether the property comes from a getter, e.g. of a relation, or a setter rather than from a column.
     */
    private function isAccessorProperty(
        ClassReflection $modelClass,
        string $name,
        Type $type,
        bool $isWritable
    ): bool {
        // `BaseActiveRecord::__set()` never calls a setter for a column
        if ($this->baseObjectPropertyAnalyzer->hasPropertySetter($modelClass, $name)) {
            return true;
        }

        if (!$this->baseObjectPropertyAnalyzer->hasPropertyGetter($modelClass, $name)) {
            return false;
        }

        // A writable scalar without a setter is a column, whose getter `BaseActiveRecord::__get()` never calls
        return !$isWritable || !TypeCombinator::removeNull($type)->isScalar()->yes();
    }
}
