<?php

declare(strict_types=1);

namespace app\unscoped;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\Post;

use function PHPStan\Testing\assertType;

function withoutConfig(): void
{
    assertType('int<0, max>|numeric-string', Post::find()->count());
}
