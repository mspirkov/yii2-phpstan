<?php

declare(strict_types=1);

namespace app\models;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\UnsealedConfigPost;
use yii\base\Behavior;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;

use function PHPStan\Testing\assertType;

/**
 * @param array{class: class-string<BlameableBehavior>, ...} $config
 */
function unsealedConfig(UnsealedConfigPost $post, array $config): void
{
    assertType(TimestampBehavior::class . '<' . UnsealedConfigPost::class . '>|null', $post->getBehavior('timestamp'));

    $post->attachBehavior('blameable', $config);

    assertType(
        BlameableBehavior::class . '<' . UnsealedConfigPost::class . '&behaviors(blameable: '
        . BlameableBehavior::class . ')>',
        $post->getBehavior('blameable')
    );
}

/**
 * @param array<string, mixed> $config
 */
function skippedUnsealedConfig(UnsealedConfigPost $post, array $config): void
{
    assertType(Behavior::class . '<' . UnsealedConfigPost::class . '>|null', $post->getBehavior('sluggable'));

    $post->attachBehavior('general', $config);

    assertType(Behavior::class . '<' . UnsealedConfigPost::class . '>|null', $post->getBehavior('general'));
}
