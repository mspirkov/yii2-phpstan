<?php

declare(strict_types=1);

namespace app\models;

use Closure;
use Countable;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\Attributes;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\Bag;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\CustomArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\DocFinalArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\ExtendedArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\FormModel;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\Holder;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\Item;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\KeyExistsArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\MagicArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\Passthrough;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\Record;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\SettingsModel;
use stdClass;
use yii\base\Model;
use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

/**
 * @param array{a: int, b: array{c: string}, 'x.y': bool, 0: string} $shape
 * @param array{a?: int} $optional
 * @param array{a?: int, 'a.b'?: string} $optionalDotted
 * @param array{k1?: int, 'a.b'?: string, a?: array{b: float}, k2?: int, k3?: int, k4?: int, k5?: int, k6?: int, k7?: int, k8?: int, k9?: int} $manyOptional
 * @param array{a: int}|array{b: string} $shapeUnion
 * @param 'a'|0 $unionKey
 * @param class-string<ExtendedArrayHelper> $helper
 */
function shapes(
    array $shape,
    array $optional,
    array $optionalDotted,
    array $manyOptional,
    array $shapeUnion,
    $unionKey,
    string $helper
): void {
    assertType('int', ArrayHelper::getValue($shape, 'a'));
    assertType('string', ArrayHelper::getValue($shape, 0));
    assertType('string', ArrayHelper::getValue($shape, '0'));
    assertType('int|string', ArrayHelper::getValue($shape, $unionKey));

    assertType('null', ArrayHelper::getValue($shape, 'missing'));
    assertType("'def'", ArrayHelper::getValue($shape, 'missing', 'def'));
    assertType('int|null', ArrayHelper::getValue($optional, 'a'));
    assertType('int|null', ArrayHelper::getValue($shapeUnion, 'a'));
    assertType('int', ArrayHelper::getValue($optional, 'a', 0));

    assertType('string', ArrayHelper::getValue($shape, 'b.c'));
    assertType('null', ArrayHelper::getValue($shape, 'b.missing'));
    assertType('bool', ArrayHelper::getValue($shape, 'x.y'));
    assertType('string|null', ArrayHelper::getValue($optionalDotted, 'a.b'));
    assertType('float|string|null', ArrayHelper::getValue($manyOptional, 'a.b'));
    assertType('string', ArrayHelper::getValue($shape, ['b', 'c']));

    assertType('int<0, max>', ArrayHelper::getValue($shape, static fn(array $array): int => count($array)));
    assertType(
        "array{a: int, b: array{c: string}, 'x.y': bool, 0: string}",
        ArrayHelper::getValue($shape, Closure::fromCallable([Passthrough::class, 'value']))
    );
    assertType('int', ExtendedArrayHelper::getValue($shape, 'a'));
    assertType('int', $helper::getValue($shape, 'a'));
}

/**
 * @param array<string, int> $map
 * @param array<int, Item> $items
 * @param array<int, array{count: int}> $nested
 * @param list<string> $list
 * @param array{a: int}|null $nullableShape
 * @param array{count: int}|Item $arrayOrObject
 */
function generalArrays(
    array $map,
    array $items,
    array $nested,
    array $list,
    ?array $nullableShape,
    $arrayOrObject,
    string $string,
    int $index
): void {
    assertType('int|null', ArrayHelper::getValue($map, 'foo'));
    assertType('int', ArrayHelper::getValue($map, 'foo', 0));
    assertType('int|null', ArrayHelper::getValue($map, 'foo.bar'));
    assertType('string|null', ArrayHelper::getValue($list, 0));
    assertType('string|null', ArrayHelper::getValue($list, '0'));
    assertType('string|null', ArrayHelper::getValue($list, $index));
    assertType('int', ArrayHelper::getValue($nested, [$index, 'count'], 0));
    assertType('int', ArrayHelper::getValue($items, [$index, 'count'], 0));

    assertType('int|null', ArrayHelper::getValue($nullableShape, 'a'));
    assertType('int', ArrayHelper::getValue($nullableShape, 'a', 0));
    assertType('int|null', ArrayHelper::getValue($nullableShape, $index));
    assertType('int', ArrayHelper::getValue($arrayOrObject, 'count'));
    assertType("'def'", ArrayHelper::getValue('scalar', 'foo', 'def'));
    assertType('5', ArrayHelper::getValue($string, 'a.b', ['b' => 5]));
    assertType('5', ArrayHelper::getValue($nullableShape, 'x.b', ['b' => 5]));
}

/**
 * @param array<string, int> $map
 * @param non-empty-list<string> $list
 */
function knownKeys(array $map, array $list): void
{
    assertType('string', ArrayHelper::getValue($list, 0));

    if (isset($map['foo'])) {
        assertType('int', ArrayHelper::getValue($map, 'foo'));
    }

    if (array_key_exists('bar', $map)) {
        assertType('int', ArrayHelper::getValue($map, 'bar'));
    }

    $map['baz'] = 5;
    assertType('5', ArrayHelper::getValue($map, 'baz'));
}

/**
 * @param array{a: int|null} $shape
 */
function narrowedValues(Holder $holder, array $shape): void
{
    if ($holder->nullableItem !== null) {
        assertType(Item::class, ArrayHelper::getValue($holder, 'nullableItem'));
        assertType('int', ArrayHelper::getValue($holder, 'nullableItem.count'));
        assertType('int', ArrayHelper::getValue($holder, ['nullableItem', 'count']));
    }

    if ($shape['a'] !== null) {
        assertType('int', ArrayHelper::getValue($shape, 'a'));
    }
}

/**
 * @param Item&Countable $countableItem
 * @param Model&Countable $countableModel
 */
function objects(
    Holder $holder,
    Item $item,
    Item $countableItem,
    Model $countableModel,
    Record $record,
    Bag $bag,
    SettingsModel $settings,
    FormModel $form
): void {
    assertType('int', ArrayHelper::getValue($item, 'count'));
    assertType('string', ArrayHelper::getValue($item, 'label'));
    assertType('int', ArrayHelper::getValue($countableItem, 'count'));
    assertType('string', ArrayHelper::getValue($bag, 'label'));
    assertType('int', ArrayHelper::getValue($holder, 'item.count'));
    assertType('string|null', ArrayHelper::getValue($holder, 'item.name'));
    assertType('float', ArrayHelper::getValue($holder, 'magic'));
    assertType('int|null', ArrayHelper::getValue($holder, 'nullableItem.count'));
    assertType('int', ArrayHelper::getValue($holder, 'nullableItem.count', 0));
    assertType('int', ArrayHelper::getValue($holder, ['nullableItem', 'count'], 0));
    assertType('string|null', ArrayHelper::getValue($holder, ['bag', 'label']));

    assertType('int', ArrayHelper::getValue($record, 'count'));
    assertType('int|null', ArrayHelper::getValue($record, 'item.count'));
    assertType('int|null', ArrayHelper::getValue($holder, 'record.count'));
    assertType('int', ArrayHelper::getValue($settings, 'count'));
    assertType('string', ArrayHelper::getValue($countableModel, 'scenario'));
    assertType('int', ArrayHelper::getValue($form, 'count'));
}

/**
 * @param array{a: int, b: array{c: string}} $shape
 * @param array<string, int> $map
 * @param array{m: mixed} $mixedShape
 * @param array<int, string> $keys
 * @param array{0: 'b', 1?: 'c'} $optionalPath
 * @param list<mixed> $args
 * @param object{foo: int} $objectShape
 * @param array{count: int}|Item $arrayOrObject
 * @param array{settings: SettingsModel} $settingsShape
 * @param class-string<ArrayHelper> $helper
 * @param class-string<ExtendedArrayHelper>|class-string<KeyExistsArrayHelper> $finalHelper
 * @param class-string<ExtendedArrayHelper>|class-string<MagicArrayHelper> $magicHelper
 * @param class-string<DocFinalArrayHelper> $docFinalHelper
 * @param never $never
 */
function skipped(
    array $shape,
    array $map,
    array $mixedShape,
    array $keys,
    array $optionalPath,
    Holder $holder,
    Record $record,
    Bag $bag,
    object $objectShape,
    stdClass $std,
    Attributes $attributes,
    FormModel $form,
    $arrayOrObject,
    array $settingsShape,
    array $args,
    string $helper,
    string $finalHelper,
    string $magicHelper,
    string $docFinalHelper,
    string $key,
    int $index,
    bool $flag,
    float $float,
    $mixed,
    $never
): void {
    assertType('mixed', ArrayHelper::getValue($shape));
    assertType('mixed', ArrayHelper::getValue(...[$shape, 'a']));
    assertType('mixed', ArrayHelper::getValue($shape, ...$args));
    assertType('mixed', ArrayHelper::getValue($shape, 'a', null, true));
    assertType('mixed', CustomArrayHelper::getValue($shape, 'a'));
    assertType('mixed', KeyExistsArrayHelper::getValue($shape, 'a'));
    assertType('mixed', $helper::getValue($shape, 'a'));
    assertType('mixed', $finalHelper::getValue($shape, 'a'));
    assertType('mixed', $magicHelper::getValue($shape, 'a'));
    assertType('mixed', $docFinalHelper::getValue($shape, 'a'));
    assertType('bool', ArrayHelper::isIndexed($shape));

    assertType('mixed', ArrayHelper::getValue($shape, $never));
    assertType('mixed', ArrayHelper::getValue($never, 'a'));

    assertType('mixed', ArrayHelper::getValue($shape, $keys));
    assertType('mixed', ArrayHelper::getValue($shape, ['x' => 'a']));
    assertType('mixed', ArrayHelper::getValue($shape, []));
    assertType('mixed', ArrayHelper::getValue($shape, $optionalPath));
    assertType('mixed', ArrayHelper::getValue($holder, ['undefined', 'count']));

    assertType('mixed', ArrayHelper::getValue($map, $key));
    assertType('mixed', ArrayHelper::getValue($arrayOrObject, 0));
    assertType('mixed', ArrayHelper::getValue($arrayOrObject, $index));
    assertType('mixed', ArrayHelper::getValue($shape, $float));
    assertType('mixed', ArrayHelper::getValue($shape, 1.5));
    assertType('mixed', ArrayHelper::getValue($shape, $flag));
    assertType('mixed', ArrayHelper::getValue($mixed, 'foo'));
    assertType('mixed', ArrayHelper::getValue($mixed, 0));
    assertType('mixed', ArrayHelper::getValue($mixedShape, 'm.foo'));

    assertType('mixed', ArrayHelper::getValue($holder, 'undefined'));
    assertType('mixed', ArrayHelper::getValue($holder, 'undefined.count'));
    assertType('mixed', ArrayHelper::getValue($holder, 'secret'));
    assertType('mixed', ArrayHelper::getValue($holder, 'bag.label'));
    assertType('mixed', ArrayHelper::getValue($holder, 'record.status'));
    assertType('mixed', ArrayHelper::getValue($record, 'password', 'def'));
    assertType('mixed', ArrayHelper::getValue($settingsShape, 'settings.count'));
    assertType('mixed', ArrayHelper::getValue($bag, 'size'));
    assertType('mixed', ArrayHelper::getValue($bag, 'label.length'));
    assertType('mixed', ArrayHelper::getValue($objectShape, 'foo'));
    assertType('mixed', ArrayHelper::getValue($std, ''));
    assertType('mixed', ArrayHelper::getValue($std, ['']));
    assertType('mixed', ArrayHelper::getValue($std, '.x'));
    assertType('mixed', ArrayHelper::getValue($std, 'a.b'));
    assertType('mixed', ArrayHelper::getValue($attributes, 'a.b', 42));
    assertType('mixed', ArrayHelper::getValue($form, 'title'));
    assertType('mixed', ArrayHelper::getValue($form, 'item.count'));
}
