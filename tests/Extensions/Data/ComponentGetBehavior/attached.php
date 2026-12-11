<?php

declare(strict_types=1);

namespace app\models;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\Post;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\VariablePost;
use yii\base\Behavior;
use yii\behaviors\AttributeTypecastBehavior;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\OptimisticLockBehavior;
use yii\behaviors\TimestampBehavior;

use function PHPStan\Testing\assertType;

function attached(Post $post): void
{
    $post->attachBehavior('optimisticLock', OptimisticLockBehavior::class);
    $post->attachBehaviors(['typecastAttributes' => AttributeTypecastBehavior::class]);

    assertType(
        OptimisticLockBehavior::class . '<' . Post::class . '&behaviors(optimisticLock: '
        . OptimisticLockBehavior::class . ', typecastAttributes: ' . AttributeTypecastBehavior::class . ')>',
        $post->getBehavior('optimisticLock')
    );
    assertType(
        AttributeTypecastBehavior::class . '<' . Post::class . '&behaviors(optimisticLock: '
        . OptimisticLockBehavior::class . ', typecastAttributes: ' . AttributeTypecastBehavior::class . ')>',
        $post->getBehavior('typecastAttributes')
    );
    assertType(
        TimestampBehavior::class . '<' . Post::class . '&behaviors(optimisticLock: '
        . OptimisticLockBehavior::class . ', typecastAttributes: ' . AttributeTypecastBehavior::class . ')>|null',
        $post->getBehavior('timestamp')
    );
}

function replaced(Post $post, string $definition): void
{
    $post->attachBehavior('timestamp', BlameableBehavior::class);

    assertType(
        BlameableBehavior::class . '<' . Post::class . '&behaviors(timestamp: ' . BlameableBehavior::class . ')>',
        $post->getBehavior('timestamp')
    );

    $post->attachBehavior('timestamp', $definition);

    assertType(
        Behavior::class . '<' . Post::class . '&behaviors(timestamp: ' . Behavior::class . ')>',
        $post->getBehavior('timestamp')
    );
}

function detached(Post $post): void
{
    $post->attachBehavior('optimisticLock', OptimisticLockBehavior::class);
    $post->detachBehavior('timestamp');
    $post->detachBehavior('optimisticLock');

    assertType(Post::class . '&behaviors(timestamp: null)', $post);
    assertType('null', $post->getBehavior('timestamp'));
    assertType(
        BlameableBehavior::class . '<' . Post::class . '&behaviors(timestamp: null)>|null',
        $post->getBehavior('blameable')
    );
    assertType(
        Behavior::class . '<' . Post::class . '&behaviors(timestamp: null)>|null',
        $post->getBehavior('optimisticLock')
    );
}

function detachedAll(Post $post): void
{
    $post->detachBehaviors();

    assertType('null', $post->getBehavior('timestamp'));
    assertType('null', $post->getBehavior('blameable'));

    $post->attachBehavior('timestamp', BlameableBehavior::class);

    assertType(
        BlameableBehavior::class . '<' . Post::class . '&behaviors(timestamp: ' . BlameableBehavior::class
        . ', blameable: null, typecast: null, slug: null, object: null, notBehavior: null, dynamic: null,'
        . ' attribute: null)>',
        $post->getBehavior('timestamp')
    );
}

function differentBranches(Post $post, bool $flag): void
{
    if ($flag) {
        $post->attachBehavior('lock', OptimisticLockBehavior::class);
    } else {
        $post->attachBehavior('lock', AttributeTypecastBehavior::class);
    }

    assertType(
        AttributeTypecastBehavior::class . '<' . Post::class . '&behaviors(lock: ' . AttributeTypecastBehavior::class
        . ')>|' . OptimisticLockBehavior::class . '<' . Post::class . '&behaviors(lock: '
        . OptimisticLockBehavior::class . ')>',
        $post->getBehavior('lock')
    );
}

function skipped(VariablePost $variablePost): void
{
    $variablePost->detachBehavior('timestamp');

    assertType(VariablePost::class, $variablePost);
    assertType(Behavior::class . '<' . VariablePost::class . '>|null', $variablePost->getBehavior('timestamp'));
}
