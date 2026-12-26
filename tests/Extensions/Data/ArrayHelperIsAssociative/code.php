<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ArrayHelperIsAssociative;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperIsAssociative\IsAssociativeArrayHelper;
use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

/**
 * @param array<int, string> $intKeys
 * @param non-empty-array<string, int> $nonEmptyStringKeys
 * @param list<int> $list
 * @param array{a: int, b?: string} $shape
 * @param array{a: int, 0: string} $mixedShape
 * @param array{a: int, 0: string}|array{b: int, 1: string} $mixedShapes
 * @param array{a?: int, 0: string} $optionalStringKey
 * @param list<int>|null $nullableList
 */
function allStrings(
    array $intKeys,
    array $nonEmptyStringKeys,
    array $list,
    array $shape,
    array $mixedShape,
    array $mixedShapes,
    array $optionalStringKey,
    ?array $nullableList,
    string $string
): void {
    assertType('true', ArrayHelper::isAssociative($shape));
    assertType('true', ArrayHelper::isAssociative($nonEmptyStringKeys));
    assertType('true', ArrayHelper::isAssociative($shape, true));

    assertType('false', ArrayHelper::isAssociative($intKeys));
    assertType('false', ArrayHelper::isAssociative($list));
    assertType('false', ArrayHelper::isAssociative($mixedShape));
    assertType('false', ArrayHelper::isAssociative($mixedShapes));
    assertType('false', ArrayHelper::isAssociative($optionalStringKey));
    assertType('false', ArrayHelper::isAssociative([]));
    assertType('false', ArrayHelper::isAssociative($string));
    assertType('false', ArrayHelper::isAssociative($nullableList));
}

/**
 * @param array<int, string> $intKeys
 * @param non-empty-array<string, int> $nonEmptyStringKeys
 * @param list<int> $list
 * @param array{a: int, b?: string} $shape
 * @param array{a: int, 0: string} $mixedShape
 * @param array{a: int, 0: string}|array{b: int, 1: string} $mixedShapes
 * @param array{a: int, 0?: string} $optionalIntKey
 */
function anyString(
    array $intKeys,
    array $nonEmptyStringKeys,
    array $list,
    array $shape,
    array $mixedShape,
    array $mixedShapes,
    array $optionalIntKey
): void {
    assertType('true', ArrayHelper::isAssociative($shape, false));
    assertType('true', ArrayHelper::isAssociative($nonEmptyStringKeys, false));
    assertType('true', ArrayHelper::isAssociative($mixedShape, false));
    assertType('true', ArrayHelper::isAssociative($mixedShapes, false));
    assertType('true', ArrayHelper::isAssociative($optionalIntKey, false));

    assertType('false', ArrayHelper::isAssociative($intKeys, false));
    assertType('false', ArrayHelper::isAssociative($list, false));
    assertType('false', ArrayHelper::isAssociative([], false));
}

/**
 * @param list<int> $list
 * @param array{a: int, b?: string} $shape
 * @param array{a: int, 0: string} $mixedShape
 */
function unknownFlag(
    array $list,
    array $shape,
    array $mixedShape,
    bool $flag
): void {
    assertType('true', ArrayHelper::isAssociative($shape, $flag));
    assertType('false', ArrayHelper::isAssociative($list, $flag));
    assertType('bool', ArrayHelper::isAssociative($mixedShape, $flag));
}

/**
 * @param array<string, int> $stringKeys
 * @param list<int> $list
 * @param array{a: int, b?: string} $shape
 * @param array{a?: int, 0: string} $optionalStringKey
 * @param array{a: int, 0?: string} $optionalIntKey
 * @param array{a?: int} $optionalShape
 * @param array{a: int}|null $nullableShape
 * @param class-string<ArrayHelper> $helper
 * @param never $never
 */
function skipped(
    array $stringKeys,
    array $list,
    array $shape,
    array $optionalStringKey,
    array $optionalIntKey,
    array $optionalShape,
    ?array $nullableShape,
    array $array,
    $mixed,
    string $helper,
    $never
): void {
    assertType('bool', ArrayHelper::isAssociative($stringKeys));
    assertType('bool', ArrayHelper::isAssociative($stringKeys, false));
    assertType('bool', ArrayHelper::isAssociative($optionalShape));
    assertType('bool', ArrayHelper::isAssociative($optionalIntKey));
    assertType('bool', ArrayHelper::isAssociative($optionalStringKey, false));
    assertType('bool', ArrayHelper::isAssociative($nullableShape));
    assertType('bool', ArrayHelper::isAssociative($array));
    assertType('bool', ArrayHelper::isAssociative($mixed));
    assertType('bool', ArrayHelper::isAssociative($never));
    assertType('bool', ArrayHelper::isAssociative());
    assertType('bool', ArrayHelper::isAssociative(...[$list]));
    assertType('bool', ArrayHelper::isAssociative($list, true, true));
    assertType('bool', IsAssociativeArrayHelper::isAssociative($shape));
    assertType('bool', $helper::isAssociative($shape));
}
