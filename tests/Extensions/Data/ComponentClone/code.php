<?php

declare(strict_types=1);

namespace app\models;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentClone\Post;
use stdClass;
use yii\base\Behavior;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;

use function PHPStan\Testing\assertType;

function cloned(Post $post, stdClass $object, bool $flag): void
{
    $post->attachBehavior('blameable', BlameableBehavior::class);
    $post->detachBehavior('timestamp');
    $copy = clone $post;

    assertType(Post::class, $copy);
    assertType(TimestampBehavior::class . '<' . Post::class . '>|null', $copy->getBehavior('timestamp'));
    assertType(Behavior::class . '<' . Post::class . '>|null', $copy->getBehavior('blameable'));
    assertType(
        Post::class . '&behaviors(blameable: ' . BlameableBehavior::class . ', timestamp: null)',
        $post
    );
    assertType(Post::class . '|' . stdClass::class, clone ($flag ? $post : $object));
}

function skipped(Post $post, stdClass $object): void
{
    assertType(Post::class, clone $post);
    assertType(stdClass::class, clone $object);
}
