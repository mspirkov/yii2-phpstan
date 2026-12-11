<?php

declare(strict_types=1);

namespace app\models;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\Article;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\CounterBehavior;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\Gadget;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\Post;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\ValueBehavior;
use yii\behaviors\TimestampBehavior;

use function PHPStan\Testing\assertType;

function owner(Post $post, Gadget $gadget): void
{
    $behavior = $post->getBehavior('timestamp');
    if ($behavior !== null) {
        assertType(Post::class . '|null', $behavior->owner);
    }

    assertType(ValueBehavior::class . '<' . Gadget::class . ', string>|null', $gadget->getBehavior('value'));
}

/**
 * @param TimestampBehavior<Article> $behavior
 */
function skippedOwner(Post $post, Gadget $gadget, TimestampBehavior $behavior): void
{
    assertType(TimestampBehavior::class . '|null', $gadget->getBehavior('timestamp'));
    assertType(CounterBehavior::class . '|null', $gadget->getBehavior('counter'));

    $post->attachBehavior('article', $behavior);

    assertType(TimestampBehavior::class . '<' . Article::class . '>', $post->getBehavior('article'));
}
