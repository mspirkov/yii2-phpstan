<?php

declare(strict_types=1);

namespace app\scalar\joins;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar\Post;

use function PHPStan\Testing\assertType;

/**
 * @param array{'author'} $args
 */
function joinArguments(array $args): void
{
    assertType('int|false', Post::find()->joinWith('author', eagerLoading: false)->select('id')->scalar());
    assertType('int|false|null', Post::find()->joinWith(...$args)->select('id')->scalar());
}
