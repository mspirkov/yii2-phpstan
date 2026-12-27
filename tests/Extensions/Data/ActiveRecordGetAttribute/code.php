<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ActiveRecordGetAttribute;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute\Article;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute\Bag;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute\CounterBehavior;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute\Document;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute\LogEntry;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute\OverridingPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute\Post;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute\Session;
use MongoDB\BSON\ObjectId;
use yii\db\ActiveRecord;

use function PHPStan\Testing\assertType;

function attributes(Post $post, Document $document): void
{
    assertType('int', $post->getAttribute('id'));
    assertType('string', $post->getAttribute('title'));
    assertType('int<1, max>|null', $post->getAttribute('author_id'));
    assertType("'draft'|'published'", $post->getAttribute('status'));
    assertType('string', $post->getAttribute('created_at'));
    assertType('string', $post->getAttribute('slug'));
    assertType('int', $post->getAttribute(name: 'id'));
    assertType('int', $document->getAttribute('number'));
}

function otherDatabases(Session $session, LogEntry $logEntry): void
{
    assertType('int', $session->getAttribute('id'));
    assertType('string|null', $session->getAttribute('token'));
    assertType('mixed', $session->getAttribute('article'));

    assertType(ObjectId::class, $logEntry->getAttribute('_id'));
    assertType('array<string, mixed>', $logEntry->getAttribute('context'));
    assertType('mixed', $logEntry->getAttribute('article'));
}

/**
 * @param 'id'|'title' $name
 * @param Post|Article $model
 */
function unions(Post $post, string $name, ActiveRecord $model, ?Post $nullablePost): void
{
    assertType('int|string', $post->getAttribute($name));
    assertType('int|string', $model->getAttribute('id'));
    assertType("'draft'|'published'|bool", $model->getAttribute('status'));
    assertType('int|null', $nullablePost?->getAttribute('id'));
}

/**
 * @template T of Post
 *
 * @param T $post
 */
function template(Post $post): void
{
    assertType('int', $post->getAttribute('id'));
}

function attachedBehavior(Article $article): void
{
    $article->attachBehavior('counter', CounterBehavior::class);

    assertType('string', $article->getAttribute('id'));
    assertType('mixed', $article->getAttribute('counter'));
}

/**
 * @param 'id'|'unknown' $partlyKnownName
 * @param Post|Article $model
 * @param Post|Bag $postOrBag
 */
function skipped(
    Post $post,
    string $name,
    string $partlyKnownName,
    ActiveRecord $model,
    object $postOrBag,
    ActiveRecord $record,
    OverridingPost $overridingPost
): void {
    assertType('mixed', $post->getAttribute());
    assertType('mixed', $post->getAttribute($name));
    assertType('mixed', $post->getAttribute($partlyKnownName));
    assertType('mixed', $post->getAttribute('unknown'));
    assertType('mixed', $post->getAttribute('declared'));
    assertType('mixed', $post->getAttribute('password'));
    assertType('mixed', $post->getAttribute('secret'));
    assertType('mixed', $post->getAttribute('commentCount'));
    assertType('mixed', $post->getAttribute('article'));
    assertType('mixed', $post->getAttribute('counter'));
    assertType('mixed', $post->getAttribute('isNewRecord'));
    assertType('mixed', $model->getAttribute('title'));
    assertType('mixed', $postOrBag->getAttribute('id'));
    assertType('mixed', $record->getAttribute('id'));
    assertType('mixed', $overridingPost->getAttribute('views'));
}
