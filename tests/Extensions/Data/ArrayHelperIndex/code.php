<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ArrayHelperIndex;

use ArrayObject;
use Closure;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperIndex\GetValueArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperIndex\IndexArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperIndex\Item;
use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

/**
 * @param list<array{id: int, code?: string}> $rows
 * @param non-empty-list<array{id: int, code?: string}> $nonEmpty
 * @param list<Item> $items
 * @param 'id'|'code' $unionKey
 * @param 'id'|null $nullableKey
 */
function keys(array $rows, array $nonEmpty, array $items, string $unionKey, ?string $nullableKey): void
{
    assertType('array<int, array{id: int, code?: string}>', ArrayHelper::index($rows, 'id'));
    assertType('array<int, array{id: int, code?: string}>', ArrayHelper::index($rows, 'id', null));
    assertType('array<int, array{id: int, code?: string}>', ArrayHelper::index($rows, 'id', []));
    assertType('array<int|string, array{id: int, code?: string}>', ArrayHelper::index($rows, $unionKey));
    assertType(
        'array<string, array{id: int, code?: string}>',
        ArrayHelper::index($rows, static fn(array $row): string => implode(',', $row))
    );

    assertType('array<int, ' . Item::class . '>', ArrayHelper::index($items, 'id'));
    assertType('array<int, ' . Item::class . '>', ArrayHelper::index($items, 'parent.id'));

    // An element is discarded when its key is `null`
    assertType('non-empty-array<int, array{id: int, code?: string}>', ArrayHelper::index($nonEmpty, 'id'));
    assertType('array<string, array{id: int, code?: string}>', ArrayHelper::index($nonEmpty, 'code'));
    assertType('array{}', ArrayHelper::index($nonEmpty, 'missing'));
    assertType('array{}', ArrayHelper::index($nonEmpty, null));
    assertType('array<int, array{id: int, code?: string}>', ArrayHelper::index($nonEmpty, $nullableKey));

    assertType('array{}', ArrayHelper::index([], 'id'));
}

/**
 * A float key becomes a string, unlike a float group.
 *
 * @param list<array{price: float, active: bool, weight: float|null}> $rows
 */
function castKeys(array $rows): void
{
    assertType(
        'array<int|string, array{price: float, active: bool, weight: float|null}>',
        ArrayHelper::index($rows, 'price')
    );

    assertType(
        'array<int|string, array{price: float, active: bool, weight: float|null}>',
        ArrayHelper::index($rows, 'weight')
    );

    assertType(
        'array<0|1, array{price: float, active: bool, weight: float|null}>',
        ArrayHelper::index($rows, 'active')
    );

    assertType(
        'array<int, non-empty-list<array{price: float, active: bool, weight: float|null}>>',
        ArrayHelper::index($rows, null, 'price')
    );
}

/**
 * @param list<array{id: int, type: string, code?: string}> $rows
 * @param non-empty-list<array{id: int, type: string}> $nonEmpty
 * @param list<Item> $items
 * @param Closure(Item): string $closure
 * @param 'type'|array{'id'} $unionGroup
 * @param 'id'|null $nullableKey
 */
function groups(
    array $rows,
    array $nonEmpty,
    array $items,
    Closure $closure,
    $unionGroup,
    ?string $nullableKey
): void {
    assertType(
        'array<string, non-empty-list<array{id: int, type: string, code?: string}>>',
        ArrayHelper::index($rows, null, 'type')
    );

    assertType(
        'array<string, non-empty-array<int, array{id: int, type: string, code?: string}>>',
        ArrayHelper::index($rows, 'id', ['type'])
    );

    assertType(
        'non-empty-array<string, non-empty-array<int, non-empty-list<array{id: int, type: string}>>>',
        ArrayHelper::index($nonEmpty, null, ['type', 'id'])
    );

    assertType('array<string, non-empty-list<' . Item::class . '>>', ArrayHelper::index($items, null, $closure));
    assertType(
        'array<string, non-empty-array<int, non-empty-list<' . Item::class . '>>>',
        ArrayHelper::index($items, null, [$closure, 'id'])
    );

    // A group stays empty when the keys of all its elements are `null`
    assertType(
        'array<string, array<string, array{id: int, type: string, code?: string}>>',
        ArrayHelper::index($rows, 'code', 'type')
    );

    assertType('non-empty-array<string, array{}>', ArrayHelper::index($nonEmpty, 'missing', 'type'));

    // Every value that the arguments may have adds its own result
    assertType(
        'non-empty-array<string, non-empty-array<int, array{id: int, type: string}>>',
        ArrayHelper::index($nonEmpty, $nullableKey, 'type')
    );

    assertType(
        'non-empty-array<int|string, non-empty-array<int, array{id: int, type: string}>>',
        ArrayHelper::index($nonEmpty, 'id', $unionGroup)
    );
}

/**
 * @param list<array{id: int, object: Item}> $rows
 * @param list<mixed> $mixedRows
 */
function unresolvedParts(array $rows, array $mixedRows, string $name, Closure $closure): void
{
    assertType('array<array{id: int, object: ' . Item::class . '}>', ArrayHelper::index($rows, $name));
    assertType('array<array{id: int, object: ' . Item::class . '}>', ArrayHelper::index($rows, 'object'));
    assertType(
        'array<non-empty-array<int, array{id: int, object: ' . Item::class . '}>>',
        ArrayHelper::index($rows, 'id', $name)
    );

    assertType(
        'array<non-empty-array<int, array{id: int, object: ' . Item::class . '}>>',
        ArrayHelper::index($rows, 'id', $closure)
    );

    assertType('array<mixed>', ArrayHelper::index($mixedRows, 'id'));
}

/**
 * @param list<array{id: int}> $rows
 * @param list<array{id: int}>|null $nullableRows
 * @param ArrayObject<int, array{id: int}> $object
 * @param list<string> $groups
 * @param array{'id', ...<int, string>} $unsealedGroups
 * @param 'id'|null $nullableGroup
 * @param array{0: 'id', 1?: 'id'} $optionalGroups
 * @param class-string<ArrayHelper> $helper
 * @param never $never
 */
function skipped(
    array $rows,
    ?array $nullableRows,
    ArrayObject $object,
    $mixed,
    array $groups,
    array $unsealedGroups,
    ?string $nullableGroup,
    array $optionalGroups,
    string $helper,
    $never
): void {
    assertType('array', ArrayHelper::index($rows));
    assertType('array', ArrayHelper::index(...[$rows, 'id']));
    assertType('array', ArrayHelper::index($nullableRows, 'id'));
    assertType('array', ArrayHelper::index($object, 'id'));
    assertType('array', ArrayHelper::index($mixed, 'id'));
    assertType('array', ArrayHelper::index($never, 'id'));
    assertType('array', ArrayHelper::index($rows, 'id', $groups));
    assertType('array', ArrayHelper::index($rows, 'id', $unsealedGroups));
    assertType('array', ArrayHelper::index($rows, 'id', $mixed));
    assertType('array', ArrayHelper::index($rows, 'id', $nullableGroup));
    assertType('array', ArrayHelper::index($rows, 'id', $optionalGroups));
    assertType('array', IndexArrayHelper::index($rows, 'id'));
    assertType('array', GetValueArrayHelper::index($rows, 'id'));
    assertType('array', $helper::index($rows, 'id'));
}
