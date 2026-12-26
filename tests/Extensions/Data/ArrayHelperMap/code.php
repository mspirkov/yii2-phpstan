<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ArrayHelperMap;

use ArrayObject;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperMap\GetValueArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperMap\Item;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperMap\MapArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperMap\Record;
use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

/**
 * Names without a dot are read through `array_column()`.
 *
 * @param list<array{id: int, code: string, name: string|null, email?: string, 5: bool}> $rows
 * @param non-empty-list<array{id: int, name: string, email?: string}> $nonEmpty
 * @param list<array{id: int, name: string}|null> $nullableRows
 * @param array<int, array<string, int>> $maps
 * @param 'id'|'code' $unionName
 */
function arrayColumns(array $rows, array $nonEmpty, array $nullableRows, array $maps, string $unionName): void
{
    assertType('array<int, string|null>', ArrayHelper::map($rows, 'id', 'name'));
    assertType('array<int, string|null>', ArrayHelper::map($rows, 'id', 'name', null));
    assertType('array<string, int>', ArrayHelper::map($rows, 'code', 'id'));
    assertType('array<int, bool>', ArrayHelper::map($rows, 'id', '5'));
    assertType('array<int|string, string|null>', ArrayHelper::map($rows, $unionName, 'name'));
    assertType('array<int, string>', ArrayHelper::map($nullableRows, 'id', 'name'));
    assertType('array<int, int>', ArrayHelper::map($maps, 'id', 'count'));

    // A row without the value is skipped, and one without the key gets the next integer
    assertType('array<int, string>', ArrayHelper::map($rows, 'id', 'email'));
    assertType('array<int, int>', ArrayHelper::map($rows, 'missing', 'id'));
    assertType('array{}', ArrayHelper::map($rows, 'id', 'missing'));

    assertType('non-empty-array<int, string>', ArrayHelper::map($nonEmpty, 'id', 'name'));
    assertType('array<int, string>', ArrayHelper::map($nonEmpty, 'id', 'email'));
    assertType('array{}', ArrayHelper::map([], 'id', 'name'));
}

/**
 * @param list<Item> $items
 * @param non-empty-list<Record> $records
 * @param list<array{count: string, name: int}|Item> $mixedItems
 */
function objectColumns(array $items, array $records, array $mixedItems): void
{
    assertType('array<int, string|null>', ArrayHelper::map($items, 'count', 'name'));
    assertType('array<int|string, int>', ArrayHelper::map($items, 'label', 'count'));
    assertType('array<int|string, int|string|null>', ArrayHelper::map($mixedItems, 'count', 'name'));

    // `Component::__isset()` hides `null` from `array_column()`, unlike a declared property
    assertType('array<int, string>', ArrayHelper::map($records, 'id', 'title'));
    assertType('non-empty-array<int, string|null>', ArrayHelper::map($records, 'id', 'note'));
    assertType('non-empty-array<int|string, int>', ArrayHelper::map($records, 'title', 'id'));
}

/**
 * Other names are read through `getValue()`, which gives `null` instead of skipping a row.
 *
 * @param list<array{id: int, name?: string, type: string, author: array{name: string}}> $rows
 * @param non-empty-list<array{id: int, name: string, type: string}> $nonEmpty
 * @param list<Record> $records
 * @param 'id'|'author.name' $maybeDotted
 * @param 'type'|null $nullableGroup
 */
function values(
    array $rows,
    array $nonEmpty,
    array $records,
    string $maybeDotted,
    ?string $nullableGroup
): void {
    assertType('array<int, string>', ArrayHelper::map($rows, 'id', 'author.name'));
    assertType('array<string, int>', ArrayHelper::map($rows, 'author.name', 'id'));
    assertType('array<int, string|null>', ArrayHelper::map($records, 'id', 'item.name'));
    assertType('array<int, int|string>', ArrayHelper::map($rows, 'id', $maybeDotted));
    assertType(
        'array<int, string>',
        ArrayHelper::map($rows, 'id', static fn(array $row): string => implode(',', $row))
    );

    assertType('array<string, non-empty-array<int, string|null>>', ArrayHelper::map($rows, 'id', 'name', 'type'));
    assertType(
        'non-empty-array<string, non-empty-array<int, string>>',
        ArrayHelper::map($nonEmpty, 'id', 'name', 'type')
    );

    assertType(
        'non-empty-array<int|string, non-empty-array<int, string>|string>',
        ArrayHelper::map($nonEmpty, 'id', 'name', $nullableGroup)
    );
}

/**
 * @param list<array{id: int, name: string, object: Item}> $rows
 * @param list<mixed> $mixedRows
 * @param list<Record> $records
 */
function unresolvedParts(array $rows, array $mixedRows, array $records, string $name): void
{
    assertType('array<int, mixed>', ArrayHelper::map($rows, 'id', $name));
    assertType('array<string>', ArrayHelper::map($rows, $name, 'name'));
    assertType('array<string>', ArrayHelper::map($rows, 'object', 'name'));
    assertType('array<non-empty-array<int, string>>', ArrayHelper::map($rows, 'id', 'name', $name));
    assertType('array', ArrayHelper::map($mixedRows, 'id', 'name'));
    assertType('array<int, mixed>', ArrayHelper::map($records, 'id', 'undefined'));
}

/**
 * @param list<array{id: int, name: string}> $rows
 * @param list<array{id: int, name: string}>|null $nullableRows
 * @param ArrayObject<int, array{id: int, name: string}> $object
 * @param class-string<ArrayHelper> $helper
 * @param never $never
 */
function skipped(array $rows, ?array $nullableRows, ArrayObject $object, $mixed, string $helper, $never): void
{
    assertType('array', ArrayHelper::map($rows, 'id'));
    assertType('array', ArrayHelper::map(...[$rows, 'id', 'name']));
    assertType('array', ArrayHelper::map($nullableRows, 'id', 'name'));
    assertType('array', ArrayHelper::map($object, 'id', 'name'));
    assertType('array', ArrayHelper::map($mixed, 'id', 'name'));
    assertType('array', ArrayHelper::map($never, 'id', 'name'));
    assertType('array', MapArrayHelper::map($rows, 'id', 'name'));
    assertType('array', GetValueArrayHelper::map($rows, 'id', 'name'));
    assertType('array', $helper::map($rows, 'id', 'name'));
}
