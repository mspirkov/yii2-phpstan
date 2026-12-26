<?php

declare(strict_types=1);

namespace app\shared;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\GetPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\Post;

use function PHPStan\Testing\assertType;

function underBothConfigs(): void
{
    assertType('int<0, max>', Post::find()->count());
    assertType('int<0, max>|numeric-string', GetPost::find()->count());
}
