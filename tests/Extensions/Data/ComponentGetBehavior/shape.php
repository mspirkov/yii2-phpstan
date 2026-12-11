<?php

declare(strict_types=1);

namespace app\models;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\GeneralArrayPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\ShapePost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\UnionShapePost;
use yii\base\Behavior;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\SluggableBehavior;
use yii\behaviors\TimestampBehavior;

use function PHPStan\Testing\assertType;

function shape(ShapePost $post, UnionShapePost $unionPost, GeneralArrayPost $generalPost): void
{
    assertType(TimestampBehavior::class . '<' . ShapePost::class . '>|null', $post->getBehavior('timestamp'));
    assertType(SluggableBehavior::class . '<' . ShapePost::class . '>|null', $post->getBehavior('sluggable'));
    assertType(
        BlameableBehavior::class . '<' . UnionShapePost::class . '>|' . TimestampBehavior::class . '<'
        . UnionShapePost::class . '>|null',
        $unionPost->getBehavior('timestamp')
    );
    assertType(
        BlameableBehavior::class . '<' . UnionShapePost::class . '>|null',
        $unionPost->getBehavior('blameable')
    );
    assertType(
        TimestampBehavior::class . '<' . GeneralArrayPost::class . '>|null',
        $generalPost->getBehavior('timestamp')
    );

    $post->detachBehavior('sluggable');

    assertType(ShapePost::class . '&behaviors(sluggable: null)', $post);
}

function skippedShape(ShapePost $post): void
{
    assertType(Behavior::class . '<' . ShapePost::class . '>|null', $post->getBehavior('undeclared'));
}
