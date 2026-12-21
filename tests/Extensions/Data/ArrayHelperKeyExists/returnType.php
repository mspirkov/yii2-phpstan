<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ArrayHelperKeyExists;

use ArrayObject;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperKeyExists\GetValueArrayHelper;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperKeyExists\Item;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperKeyExists\KeyExistsArrayHelper;
use stdClass;
use yii\base\Model;
use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

/**
 * @param array{a: int, b?: string, 1: bool} $shape
 * @param array{a: int}|array{a: string, c: int} $shapeUnion
 * @param array{a: array{b: int}, 'c.d': bool} $dottedShape
 * @param array<string, int> $map
 * @param 'a'|1 $existingKey
 * @param 'c'|'d' $missingKey
 */
function resolved(
    array $shape,
    array $shapeUnion,
    array $dottedShape,
    array $map,
    $existingKey,
    $missingKey,
    Item $item
): void
{
    assertType('true', ArrayHelper::keyExists('a', $shape));
    assertType('true', ArrayHelper::keyExists(1, $shape));
    assertType('true', ArrayHelper::keyExists('1', $shape));
    assertType('true', ArrayHelper::keyExists('a', $shape, true));
    assertType('true', ArrayHelper::keyExists($existingKey, $shape));
    assertType('true', ArrayHelper::keyExists('a', $shapeUnion));
    assertType('true', ArrayHelper::keyExists('c.d', $dottedShape));
    assertType('true', GetValueArrayHelper::keyExists('a', $shape));

    assertType('false', ArrayHelper::keyExists('c', $shape));
    assertType('false', ArrayHelper::keyExists($missingKey, $shape));
    assertType('false', ArrayHelper::keyExists('a.b', $dottedShape));
    assertType('false', ArrayHelper::keyExists('a', null));
    assertType('false', ArrayHelper::keyExists(0, 'abc'));
    assertType('false', ArrayHelper::keyExists('a', $item));

    if (isset($map['x'])) {
        assertType('true', ArrayHelper::keyExists('x', $map));
    }
}

/**
 * @param array{a: int, b?: string} $shape
 * @param array{a: int}|null $nullableShape
 * @param array<string, int> $map
 * @param 'a'|'b' $unionKey
 * @param ArrayObject<string, int> $arrayObject
 * @param class-string<ArrayHelper> $helper
 * @param never $never
 */
function skipped(
    array $shape,
    ?array $nullableShape,
    array $map,
    $unionKey,
    string $key,
    float $float,
    bool $flag,
    ArrayObject $arrayObject,
    Model $model,
    stdClass $std,
    $mixed,
    string $helper,
    $never
): void {
    assertType('bool', ArrayHelper::keyExists('b', $shape));
    assertType('bool', ArrayHelper::keyExists($unionKey, $shape));
    assertType('bool', ArrayHelper::keyExists('a', $nullableShape));
    assertType('bool', ArrayHelper::keyExists('x', $map));
    assertType('bool', ArrayHelper::keyExists('a', $arrayObject));
    assertType('bool', ArrayHelper::keyExists('a', $model));
    assertType('bool', ArrayHelper::keyExists('a', $std));
    assertType('bool', ArrayHelper::keyExists('a', $mixed));
    assertType('bool', ArrayHelper::keyExists('a', $never));

    assertType('bool', ArrayHelper::keyExists($key, $shape));
    assertType('bool', ArrayHelper::keyExists($float, $shape));
    assertType('bool', ArrayHelper::keyExists(1.0, $shape));
    assertType('bool', ArrayHelper::keyExists(true, $shape));
    assertType('bool', ArrayHelper::keyExists(null, $shape));
    assertType('bool', ArrayHelper::keyExists($never, $shape));

    assertType('bool', ArrayHelper::keyExists('a', $shape, false));
    assertType('bool', ArrayHelper::keyExists('a', $shape, $flag));
    assertType('bool', ArrayHelper::keyExists('a'));
    assertType('bool', ArrayHelper::keyExists(...['a', $shape]));
    assertType('bool', KeyExistsArrayHelper::keyExists('a', $shape));
    assertType('bool', $helper::keyExists('a', $shape));
}
