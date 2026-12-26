<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ArrayHelperGetColumn;

use ArrayObject;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetColumn\GetColumnArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetColumn\GetValueArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetColumn\Item;
use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

/**
 * @param array<string, array{id: int, email?: string, address: array{city: string}}> $rows
 * @param list<array{id: int}> $list
 * @param non-empty-array<int, array{id: int}> $nonEmpty
 * @param array<string, array{id: int}|null> $nullableRows
 * @param array<int, Item> $items
 * @param array<int, array{count: string}|Item> $mixedItems
 * @param 'id'|'email' $unionName
 */
function columns(
    array $rows,
    array $list,
    array $nonEmpty,
    array $nullableRows,
    array $items,
    array $mixedItems,
    string $unionName
): void {
    assertType('array<string, int>', ArrayHelper::getColumn($rows, 'id'));
    assertType('array<string, string|null>', ArrayHelper::getColumn($rows, 'email'));
    assertType('array<string, null>', ArrayHelper::getColumn($rows, 'missing'));
    assertType('array<string, int|string|null>', ArrayHelper::getColumn($rows, $unionName));
    assertType('array<string, string>', ArrayHelper::getColumn($rows, 'address.city'));
    assertType('array<string, string>', ArrayHelper::getColumn($rows, ['address', 'city']));
    assertType('list<int>', ArrayHelper::getColumn($list, 'id'));
    assertType('non-empty-array<int, int>', ArrayHelper::getColumn($nonEmpty, 'id'));
    assertType('array<string, int|null>', ArrayHelper::getColumn($nullableRows, 'id'));

    assertType('array<int, int>', ArrayHelper::getColumn($items, 'count'));
    assertType('array<int, int|null>', ArrayHelper::getColumn($items, 'parent.count'));
    assertType('array<int, int|string>', ArrayHelper::getColumn($mixedItems, 'count'));

    assertType('array<int, int>', ArrayHelper::getColumn($items, static fn(Item $item): int => $item->count));
    assertType(
        'array<int, ' . Item::class . '|null>',
        ArrayHelper::getColumn($items, static function (Item $item): ?Item {
            return $item->parent;
        })
    );
}

/**
 * @param array<string, array{id: int}> $rows
 * @param non-empty-array<string, array{id: int}> $nonEmpty
 * @param array{a: array{id: int}, b?: array{id: string}} $shape
 */
function keepKeys(array $rows, array $nonEmpty, array $shape, bool $keepKeys): void
{
    assertType('array<string, int>', ArrayHelper::getColumn($rows, 'id', true));
    assertType('list<int>', ArrayHelper::getColumn($rows, 'id', false));
    assertType('non-empty-list<int>', ArrayHelper::getColumn($nonEmpty, 'id', false));
    assertType('array<int<0, max>|string, int>', ArrayHelper::getColumn($rows, 'id', $keepKeys));
    assertType('array{0: int|string, 1?: int|string}', ArrayHelper::getColumn($shape, 'id', false));
}

/**
 * @param array{a: array{id: int}, b?: array{id: string}} $shape
 * @param array{a: array{id: int}, ...<string, array{id: string}>} $unsealedShape
 * @param array{a: array{id: int}}|list<array{id: string}> $arrayUnion
 * @param array<string, never> $neverRows
 * @param array<string, array{id: int|null}> $rows
 */
function shapes(array $shape, array $unsealedShape, array $arrayUnion, array $neverRows, array $rows): void
{
    assertType('array{a: int, b?: string}', ArrayHelper::getColumn($shape, 'id'));
    assertType('array{a: int, ...<string, string>}', ArrayHelper::getColumn($unsealedShape, 'id'));
    assertType("array<'a'|int<0, max>, int|string>", ArrayHelper::getColumn($arrayUnion, 'id'));
    assertType("array{'123', '345'}", ArrayHelper::getColumn([['id' => '123'], ['id' => '345']], 'id'));
    assertType('array{}', ArrayHelper::getColumn([], 'id'));
    assertType('array<string, never>', ArrayHelper::getColumn($neverRows, 'id'));

    $rows['x'] = ['id' => 5];
    assertType('5', ArrayHelper::getColumn($rows, 'id')['x']);
}

/**
 * @param array<string, array{id: int}> $rows
 * @param array<string, mixed> $mixedRows
 * @param array{a: array{id: int}, b: mixed} $partlyMixedShape
 * @param array<int, Item> $items
 */
function unresolvedValues(
    array $rows,
    array $mixedRows,
    array $partlyMixedShape,
    array $items,
    string $name
): void {
    assertType('array<string, mixed>', ArrayHelper::getColumn($rows, $name));
    assertType('list', ArrayHelper::getColumn($rows, $name, false));
    assertType('array<string, mixed>', ArrayHelper::getColumn($mixedRows, 'id'));
    assertType('array{a: int, b: mixed}', ArrayHelper::getColumn($partlyMixedShape, 'id'));
    assertType('array<int, mixed>', ArrayHelper::getColumn($items, 'undefined'));
}

/**
 * @param array<string, array{id: int}> $rows
 * @param array<string, array{id: int}>|null $nullableRows
 * @param ArrayObject<string, array{id: int}> $object
 * @param class-string<ArrayHelper> $helper
 * @param never $never
 */
function skipped(array $rows, ?array $nullableRows, ArrayObject $object, $mixed, string $helper, $never): void
{
    assertType('array', ArrayHelper::getColumn($rows));
    assertType('array', ArrayHelper::getColumn(...[$rows, 'id']));
    assertType('array', ArrayHelper::getColumn($nullableRows, 'id'));
    assertType('array', ArrayHelper::getColumn($object, 'id'));
    assertType('array', ArrayHelper::getColumn($mixed, 'id'));
    assertType('array', ArrayHelper::getColumn($never, 'id'));
    assertType('array', GetColumnArrayHelper::getColumn($rows, 'id'));
    assertType('array', GetValueArrayHelper::getColumn($rows, 'id'));
    assertType('array', $helper::getColumn($rows, 'id'));
}
