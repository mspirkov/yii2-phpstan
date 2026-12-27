<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Factories;

use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\IntegerRangeType;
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
