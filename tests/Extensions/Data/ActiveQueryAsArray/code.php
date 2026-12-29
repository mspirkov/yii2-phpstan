<?php

declare(strict_types=1);

namespace app\asarray;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\ConfiguredCreatedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\ConfiguredPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\CreatedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\CustomAttributesPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\CustomFindPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\CustomFindPostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\DefaultWithPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\DefinitionPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\InitPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\LatestPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\OnePostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\OtherFindPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\PopulatePostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\Post;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\ScopedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\UndocumentedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\User;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\VariablePost;
use Yii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\BatchQueryResult;
use yii\db\Connection;
use yii\db\Expression;

use function PHPStan\Testing\assertType;

function methods(): void
{
    assertType('array{id: int}|null', Post::find()->select('id')->asArray()->one());
    assertType('array<array{id: int}>', Post::find()->select('id')->asArray()->all());
    assertType(BatchQueryResult::class . '<(int|string), array{id: int}>', Post::find()->select('id')->asArray()->each());
    assertType(BatchQueryResult::class . '<int, array<array{id: int}>>', Post::find()->select('id')->asArray()->batch());
}

function allColumns(): void
{
    assertType('array{title: string|null, is_pinned: mixed, status: string, id: int}|null', Post::find()->asArray()->one());
    assertType('array{title: string|null, is_pinned: mixed, status: string, id: int}|null', Post::find()->select([])->asArray()->one());
    assertType('array{title: string|null, is_pinned: mixed, status: string, id: int}|null', Post::find()->select('')->asArray()->one());
    assertType('array{title: string|null, is_pinned: mixed, status: string, id: int}|null', Post::find()->leftJoin('author')->asArray()->one());
}

function virtualProperties(): void
{
    assertType('array{id: int, created_at: int}|null', User::find()->asArray()->one());
    assertType('array<string, mixed>|null', CustomAttributesPost::find()->asArray()->one());
    assertType('array{id: int}|null', CustomAttributesPost::find()->select('id')->asArray()->one());
}

function selectedColumns(): void
{
    assertType('array{id: int, title: string|null}|null', Post::find()->select(' id , title ')->asArray()->one());
    assertType('array{id: int, title: string|null}|null', Post::find()->select(['id', 'title'])->asArray()->one());
    assertType('array{name: string|null}|null', Post::find()->select(['name' => 'title'])->asArray()->one());
    assertType('array{key: int, name: string|null}|null', Post::find()->select('id AS key, title name')->asArray()->one());
    assertType('array{total: int<0, max>}|null', Post::find()->select(['total' => 'COUNT(*)'])->asArray()->one());
    assertType('array{total: int<0, max>}|null', Post::find()->select('COUNT(*) AS total')->asArray()->one());
    assertType('array{one: mixed}|null', Post::find()->select(['one' => new Expression('1')])->asArray()->one());
    assertType('array{id: mixed}|null', Post::find()->select(['id', 'author.id'])->asArray()->one());
    assertType('array{undefined: mixed}|null', Post::find()->select('undefined')->asArray()->one());
}

function chains(): void
{
    assertType('array{id: int}|null', Post::find()->asArray()->select('id')->one());
    assertType('array{id: int}|null', Post::find()->select('title')->asArray()->select('id')->one());
    assertType('array{id: int}|null', Post::find()->select('id')->where(['id' => 1])->asArray(true)->limit(1)->one());
    assertType('array{id: int}|null', Post::find()->select('id')->asArray(false)->asArray()->one());
    assertType('array{id: int|null}|null', Post::find()->rightJoin('author')->select('id')->asArray()->one());
}

function connections(Connection $db): void
{
    assertType('array{id: numeric-string}|null', Post::find()->select('id')->asArray()->one(Yii::$app->stringify));
    assertType('array<array{id: numeric-string}>', Post::find()->select('id')->asArray()->all(Yii::$app->stringify));
    assertType(
        BatchQueryResult::class . '<(int|string), array{id: numeric-string}>',
        Post::find()->select('id')->asArray()->each(100, Yii::$app->stringify)
    );
    assertType('array{id: int|numeric-string}|null', Post::find()->select('id')->asArray()->one($db));

    $stringify = Yii::$app->stringify;
    assertType('array{id: numeric-string}|null', Post::find()->select('id')->asArray()->one($stringify));
}

/**
 * @param array{0: 'id', 1?: 'title'} $optional
 * @param array{0: 'id', ...<int, string>} $unsealed
 * @param array{string} $args
 */
function unknownRows(string $column, array $optional, array $unsealed, array $args, Post $post): void
{
    assertType('array<string, mixed>|null', Post::find()->select($column)->asArray()->one());
    assertType('array<string, mixed>|null', Post::find()->select([$column])->asArray()->one());
    assertType('array<string, mixed>|null', Post::find()->select($optional)->asArray()->one());
    assertType('array<string, mixed>|null', Post::find()->select($unsealed)->asArray()->one());
    assertType('array<string, mixed>|null', Post::find()->select(...$args)->asArray()->one());
    assertType('array<string, mixed>|null', Post::find()->select('*')->asArray()->one());
    assertType('array<string, mixed>|null', Post::find()->select('MAX(id)')->asArray()->one());
    assertType('array<string, mixed>|null', Post::find()->select([new Expression('1')])->asArray()->one());
    assertType('array<string, mixed>|null', Post::find()->select('id')->addSelect('title')->asArray()->one());
    assertType('array<string, mixed>|null', Post::find()->from('author')->asArray()->one());
    assertType('array<string, mixed>|null', $post->getParent()->asArray()->one());
    assertType('array<string, mixed>|null', UndocumentedPost::find()->asArray()->one());
    assertType('array<string, mixed>|null', ActiveRecord::find()->asArray()->one());
}

/**
 * @param array{bool} $args
 */
function withoutAsArray(bool $value, array $args): void
{
    assertType(Post::class . '|null', Post::find()->one());
    assertType(Post::class . '|null', Post::find()->asArray(false)->one());
    assertType('array<string, mixed>|' . Post::class . '|null', Post::find()->asArray($value)->one());
    assertType('array<string, mixed>|' . Post::class . '|null', Post::find()->asArray(...$args)->one());
}

/**
 * @param ActiveQuery<Post> $query
 */
function variables(ActiveQuery $query): void
{
    assertType('array<string, mixed>|null', $query->asArray()->one());

    $rows = Post::find()->asArray();
    $rows->select(['total' => 'COUNT(*)']);
    assertType('array<string, mixed>|null', $rows->one());
}

function queryClasses(CustomFindPostQuery $query, PopulatePostQuery $populateQuery, OnePostQuery $oneQuery): void
{
    assertType('array{id: int}|null', CustomFindPost::find()->select('id')->asArray()->one());
    assertType('array{id: int}|null', CustomFindPost::find()->latest()->asArray()->one());
    assertType('array<array<string, mixed>>', $query->asArray()->all());
    assertType('array{id: int}|null', CustomFindPost::find()->asArray()->latest()->one());
    assertType(Post::class . '|null', $populateQuery->asArray()->one());
    assertType('array{custom: int}|null', $oneQuery->asArray()->one());
}

function customFinds(): void
{
    assertType('array{id: int}|null', ScopedPost::find()->asArray()->one());
    assertType('array{id: int}|null', CreatedPost::find()->asArray()->one());
    assertType('array<string, mixed>|null', DefaultWithPost::find()->select('id')->asArray()->one());
    assertType('array{id: int}|null', LatestPost::find()->select('id')->asArray()->one());
    assertType('array<string, mixed>|null', ConfiguredPost::find()->select('id')->asArray()->one());
    assertType('array<string, mixed>|null', ConfiguredCreatedPost::find()->select('id')->asArray()->one());
    assertType('array<string, mixed>|null', DefinitionPost::find()->select('id')->asArray()->one());
    assertType('array<string, mixed>|null', InitPost::find()->select('id')->asArray()->one());
    assertType('array<string, mixed>|null', OtherFindPost::find()->select('id')->asArray()->one());
    assertType('array{id: int}|null', VariablePost::find()->select('id')->asArray()->one());
}

function afterOpenHandlers(): void
{
    assertType('array{id: int}|null', Post::find()->select('id')->asArray()->one(Yii::$app->afterOpen));
    assertType('array<array{id: int}>', Post::find()->select('id')->asArray()->all(Yii::$app->afterOpen));

    assertType('array{id: int|numeric-string}|null', Post::find()->select('id')->asArray()->one(Yii::$app->afterOpenAttribute));
    assertType('array<array{id: int|numeric-string}>', Post::find()->select('id')->asArray()->all(Yii::$app->afterOpenAttribute));
}
