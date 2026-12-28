<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Factories;

use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\Accessory\NonEmptyArrayType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\IntegerRangeType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Creates the types that PHPStan has no single class for and several classes of the package need.
 *
 * @internal
 */
final class TypeFactory
{
    /**
     * Creates the type of an array whose keys are values of `$keyType`, cast the way PHP casts array keys.
     */
    public static function createArray(Type $keyType, Type $valueType, bool $isNonEmpty): Type
    {
        // A value that can't be a key, like an object, has no key type
        $anyKeyType = TypeCombinator::union(new IntegerType(), new StringType());
        $arrayKeyType = $keyType->toArrayKey();
        $arrayType = new ArrayType(
            $anyKeyType->isSuperTypeOf($arrayKeyType)->yes() ? $arrayKeyType : new MixedType(),
            $valueType
        );

        return $isNonEmpty ? TypeCombinator::intersect($arrayType, new NonEmptyArrayType()) : $arrayType;
    }

    /**
     * Creates `array{}`.
     */
    public static function createEmptyArray(): Type
    {
        return ConstantArrayTypeBuilder::createEmpty()->getArray();
    }

    /**
     * Creates `list<T>`.
     */
    public static function createList(Type $valueType): Type
    {
        return TypeCombinator::intersect(new ArrayType(new IntegerType(), $valueType), new AccessoryArrayListType());
    }

    /**
     * Creates `non-empty-list<T>`.
     */
    public static function createNonEmptyList(Type $valueType): Type
    {
        return TypeCombinator::intersect(
            new ArrayType(new IntegerType(), $valueType),
            new AccessoryArrayListType(),
            new NonEmptyArrayType()
        );
    }

    /**
     * Creates `int<0, max>`.
     */
    public static function createNonNegativeInteger(): Type
    {
        return IntegerRangeType::fromInterval(0, null);
    }

    /**
     * Creates `numeric-string`.
     */
    public static function createNumericString(): Type
    {
        return TypeCombinator::intersect(new StringType(), new AccessoryNumericStringType());
    }
}
