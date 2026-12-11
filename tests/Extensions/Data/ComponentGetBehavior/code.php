<?php

declare(strict_types=1);

namespace app\models;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\Article;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\ArrayHelperMergedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\BooleanKeyPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\ConditionalPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\ConfigMergerPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\MergedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\MergeOverridingPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\Post;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\VariablePost;
use yii\base\Behavior;
use yii\behaviors\AttributeBehavior;
use yii\behaviors\AttributeTypecastBehavior;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\OptimisticLockBehavior;
use yii\behaviors\SluggableBehavior;
use yii\behaviors\TimestampBehavior;

use function PHPStan\Testing\assertType;

function declared(Post $post): void
{
    assertType(TimestampBehavior::class, $post->getBehavior('timestamp'));
    assertType(BlameableBehavior::class, $post->getBehavior('blameable'));
    assertType(AttributeTypecastBehavior::class, $post->getBehavior('typecast'));
    assertType(SluggableBehavior::class, $post->getBehavior(Post::SLUG_BEHAVIOR));
    assertType(AttributeBehavior::class, $post->getBehavior('object'));
    assertType(AttributeBehavior::class, $post->getBehavior('attribute'));
}

function inherited(Article $article, MergedPost $mergedPost, ConditionalPost $conditionalPost): void
{
    assertType(TimestampBehavior::class, $article->getBehavior('timestamp'));
    assertType(BlameableBehavior::class, $mergedPost->getBehavior('blameable'));
    assertType(SluggableBehavior::class, $mergedPost->getBehavior('timestamp'));
    assertType(AttributeTypecastBehavior::class, $mergedPost->getBehavior('typecastAttributes'));
    assertType(BlameableBehavior::class, $conditionalPost->getBehavior('blameable'));
    assertType(
        BlameableBehavior::class . '|' . TimestampBehavior::class,
        $conditionalPost->getBehavior('timestamp')
    );
    assertType(AttributeTypecastBehavior::class . '|null', $conditionalPost->getBehavior('debug'));
}

function mergedRecursively(ArrayHelperMergedPost $post): void
{
    assertType(BlameableBehavior::class, $post->getBehavior('blameable'));
    assertType(AttributeTypecastBehavior::class, $post->getBehavior('typecast'));
    assertType(BlameableBehavior::class, $post->getBehavior('timestamp'));
    assertType(OptimisticLockBehavior::class, $post->getBehavior('optimisticLock'));
}

/**
 * @param Post|VariablePost $postOrVariablePost
 */
function skipped(
    Post $post,
    VariablePost $variablePost,
    BooleanKeyPost $booleanKeyPost,
    ArrayHelperMergedPost $mergedPost,
    MergeOverridingPost $mergeOverridingPost,
    ConfigMergerPost $configMergerPost,
    $postOrVariablePost,
    string $name
): void {
    assertType(Behavior::class . '<' . Post::class . '>|null', $post->getBehavior('undeclared'));
    assertType(Behavior::class . '<' . Post::class . '>|null', $post->getBehavior('notBehavior'));
    assertType(Behavior::class . '<' . Post::class . '>|null', $post->getBehavior('dynamic'));
    assertType(Behavior::class . '<' . Post::class . '>|null', $post->getBehavior($name));
    assertType(Behavior::class . '<' . Post::class . '>|null', $post->getBehavior());
    assertType(Behavior::class . '<' . VariablePost::class . '>|null', $variablePost->getBehavior('timestamp'));
    assertType(Behavior::class . '<' . BooleanKeyPost::class . '>|null', $booleanKeyPost->getBehavior('timestamp'));
    assertType(Behavior::class . '<' . ArrayHelperMergedPost::class . '>|null', $mergedPost->getBehavior(Post::SLUG_BEHAVIOR));
    assertType(Behavior::class . '<' . ArrayHelperMergedPost::class . '>|null', $mergedPost->getBehavior('object'));
    assertType(Behavior::class . '<' . ArrayHelperMergedPost::class . '>|null', $mergedPost->getBehavior('dynamic'));
    assertType(Behavior::class . '<' . ArrayHelperMergedPost::class . '>|null', $mergedPost->getBehavior('attribute'));
    assertType(Behavior::class . '<' . MergeOverridingPost::class . '>|null', $mergeOverridingPost->getBehavior('timestamp'));
    assertType(Behavior::class . '<' . ConfigMergerPost::class . '>|null', $configMergerPost->getBehavior('timestamp'));
    assertType(
        Behavior::class . '<' . Post::class . '>|' . Behavior::class . '<' . VariablePost::class . '>|null',
        $postOrVariablePost->getBehavior('timestamp')
    );
}
