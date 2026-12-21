<?php

declare(strict_types=1);

namespace app\models;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\StaticCallPost;
use yii\base\Behavior;

use function PHPStan\Testing\assertType;

function skippedStaticCall(StaticCallPost $post): void
{
    assertType(Behavior::class . '<' . StaticCallPost::class . '>|null', $post->getBehavior('timestamp'));
}
