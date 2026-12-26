<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ArrayHelperIsIndexed;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperIsIndexed\IsIndexedArrayHelper;
use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

/**
 * @param array<int, string> $intKeys
 * @param non-empty-array<string, int> $nonEmptyStringKeys
 * @param list<int> $list
 * @param array{a: int, b?: string} $shape
 * @param array{a: int, 0: string} $mixedShape
 * @param array{a: int, 0: string}|array{b: int, 1: string} $mixedShapes
 * @param array{a: int, 0?: string} $optionalIntKey
 * @param array{a: int}|null $nullableShape
 */
function integerKeys(
    array $intKeys,
    array $nonEmptyStringKeys,
    array $list,
    array $shape,
    array $mixedShape,
    array $mixedShapes,
    array $optionalIntKey,
    ?array $nullableShape,
    string $string
): void {
    assertType('true', ArrayHelper::isIndexed($intKeys));
    assertType('true', ArrayHelper::isIndexed($list));
    assertType('true', ArrayHelper::isIndexed($intKeys, false));
    assertType('true', ArrayHelper::isIndexed([]));

    assertType('false', ArrayHelper::isIndexed($shape));
    assertType('false', ArrayHelper::isIndexed($nonEmptyStringKeys));
    assertType('false', ArrayHelper::isIndexed($mixedShape));
    assertType('false', ArrayHelper::isIndexed($mixedShapes));
    assertType('false', ArrayHelper::isIndexed($optionalIntKey));
    assertType('false', ArrayHelper::isIndexed($string));
    assertType('false', ArrayHelper::isIndexed($nullableShape));
}

/**
 * @param non-empty-array<string, int> $nonEmptyStringKeys
 * @param list<int> $list
 * @param non-empty-list<int> $nonEmptyList
 * @param array{a: int, b?: string} $shape
 * @param array{a: int, 0: string} $mixedShape
 */
function consecutive(
    array $nonEmptyStringKeys,
    array $list,
    array $nonEmptyList,
    array $shape,
    array $mixedShape
): void {
    assertType('true', ArrayHelper::isIndexed($list, true));
    assertType('true', ArrayHelper::isIndexed($nonEmptyList, true));
    assertType('true', ArrayHelper::isIndexed([], true));
    assertType('true', ArrayHelper::isIndexed(['a', 'b'], true));

    assertType('false', ArrayHelper::isIndexed($shape, true));
    assertType('false', ArrayHelper::isIndexed($nonEmptyStringKeys, true));
    assertType('false', ArrayHelper::isIndexed($mixedShape, true));
    assertType('false', ArrayHelper::isIndexed([1 => 'a', 2 => 'b'], true));
}

/**
 * @param array<int, string> $intKeys
 * @param list<int> $list
 * @param array{a: int, b?: string} $shape
 */
function unknownFlag(
    array $intKeys,
    array $list,
    array $shape,
    bool $flag
): void {
    assertType('true', ArrayHelper::isIndexed($list, $flag));
    assertType('false', ArrayHelper::isIndexed($shape, $flag));
    assertType('bool', ArrayHelper::isIndexed($intKeys, $flag));
}

/**
 * @param array<int, string> $intKeys
 * @param non-empty-array<int, string> $nonEmptyIntKeys
 * @param array<string, int> $stringKeys
 * @param list<int> $list
 * @param array{a?: int, 0: string} $optionalStringKey
 * @param array{a?: int} $optionalShape
 * @param list<int>|null $nullableList
 * @param class-string<ArrayHelper> $helper
 * @param never $never
 */
function skipped(
    array $intKeys,
    array $nonEmptyIntKeys,
    array $stringKeys,
    array $list,
    array $optionalStringKey,
    array $optionalShape,
    ?array $nullableList,
    array $array,
    $mixed,
    string $helper,
    $never
): void {
    assertType('bool', ArrayHelper::isIndexed($stringKeys));
    assertType('bool', ArrayHelper::isIndexed($optionalShape));
    assertType('bool', ArrayHelper::isIndexed($optionalShape, true));
    assertType('bool', ArrayHelper::isIndexed($optionalStringKey));
    assertType('bool', ArrayHelper::isIndexed($intKeys, true));
    assertType('bool', ArrayHelper::isIndexed($nonEmptyIntKeys, true));
    assertType('bool', ArrayHelper::isIndexed($nullableList));
    assertType('bool', ArrayHelper::isIndexed($array));
    assertType('bool', ArrayHelper::isIndexed($mixed));
    assertType('bool', ArrayHelper::isIndexed($never));
    assertType('bool', ArrayHelper::isIndexed());
    assertType('bool', ArrayHelper::isIndexed(...[$list]));
    assertType('bool', ArrayHelper::isIndexed($list, true, true));
    assertType('bool', IsIndexedArrayHelper::isIndexed($list));
    assertType('bool', $helper::isIndexed($list));
}
