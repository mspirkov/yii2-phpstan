<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ArrayHelperKeyExists;

use ArrayObject;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperKeyExists\KeyExistsArrayHelper;
use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

/**
 * @param array{a: int, b?: string} $shape
 * @param array<string, int> $map
 * @param array{a: int}|null $nullableShape
 * @param array{a: int}|ArrayObject<string, int> $arrayOrObject
 */
function narrowed(array $shape, array $map, ?array $nullableShape, $arrayOrObject, $mixed): void
{
    if (ArrayHelper::keyExists('b', $shape)) {
        assertType('array{a: int, b: string}', $shape);
    } else {
        assertType('array{a: int}', $shape);
    }

    if (ArrayHelper::keyExists('x', $map)) {
        assertType("non-empty-array<string, int>&hasOffset('x')", $map);
        assertType('int', $map['x']);
        assertType('int', ArrayHelper::getValue($map, 'x'));
    }

    if (!ArrayHelper::keyExists('a', $nullableShape)) {
        assertType('null', $nullableShape);
    }

    if (ArrayHelper::keyExists('a', $arrayOrObject)) {
        assertType('array{a: int}|ArrayObject<string, int>', $arrayOrObject);
    } else {
        assertType('ArrayObject<string, int>', $arrayOrObject);
    }

    if (ArrayHelper::keyExists('a', $mixed)) {
        assertType("(non-empty-array&hasOffset('a'))|ArrayAccess", $mixed);
    }
}

/**
 * @param array{a: int, b?: string} $shape
 * @param 'a'|'b' $unionKey
 */
function skipped(array $shape, string $key, $unionKey): void
{
    ArrayHelper::keyExists('b', $shape);
    assertType('array{a: int, b?: string}', $shape);

    if (ArrayHelper::keyExists('b', $shape, false)) {
        assertType('array{a: int, b?: string}', $shape);
    }

    if (ArrayHelper::keyExists($key, $shape)) {
        assertType('array{a: int, b?: string}', $shape);
    }

    if (ArrayHelper::keyExists($unionKey, $shape)) {
        assertType('array{a: int, b?: string}', $shape);
    } else {
        assertType('array{a: int, b?: string}', $shape);
    }

    if (KeyExistsArrayHelper::keyExists('b', $shape)) {
        assertType('array{a: int, b?: string}', $shape);
    }
}
