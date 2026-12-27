<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ActiveRecordAttributes;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\Article;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\Bag;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\BareSession;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\BasePost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\Document;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\DynamicSession;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\EmptySession;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\ExtendedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\KeyedSession;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\Post;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\Session;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\ShapeSession;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\UndocumentedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\UserSession;
use yii\db\ActiveRecord;
use yii\db\BaseActiveRecord;

use function PHPStan\Testing\assertType;

function declaredInTags(Post $post): void
{
    assertType("non-empty-list<'created_at'|'id'|'title'>", $post->attributes());

    foreach ($post->attributes() as $name) {
        assertType('int|string', $post->getAttribute($name));
    }
}

function returnedByOverride(Session $session, UserSession $userSession, Document $document): void
{
    assertType("non-empty-list<'id'|'token'>", $session->attributes());
    assertType("non-empty-list<'id'|'token'|'user_id'>", $userSession->attributes());
    assertType("non-empty-list<'_id'|'name'>", $document->attributes());
    assertType("array{'id', 'token'}", (new ShapeSession())->attributes());
}

/**
 * @param Article|Session $model
 */
function unions(BaseActiveRecord $model, ?Article $nullableArticle): void
{
    assertType("non-empty-list<'id'|'status'|'token'>", $model->attributes());
    assertType("non-empty-list<'id'|'status'>|null", $nullableArticle?->attributes());
}

/**
 * @param Article|UndocumentedPost $partlyKnown
 * @param Article|Bag $articleOrBag
 */
function skipped(
    BasePost $basePost,
    ActiveRecord $record,
    ActiveRecord $partlyKnown,
    object $articleOrBag
): void {
    assertType('array', $basePost->attributes());
    assertType('array', $record->attributes());
    assertType('array', $partlyKnown->attributes());
    assertType('array', $articleOrBag->attributes());
    assertType('array', (new UndocumentedPost())->attributes());
    assertType('array', (new ExtendedPost())->attributes());
    assertType('array', (new BareSession())->attributes());
    assertType('array', (new EmptySession())->attributes());
    assertType('array', (new KeyedSession())->attributes());
    assertType('array', (new DynamicSession())->attributes());
}
