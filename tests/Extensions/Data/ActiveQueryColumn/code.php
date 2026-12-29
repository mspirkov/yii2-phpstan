<?php

declare(strict_types=1);

namespace app\column;

use Closure;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryColumn\ColumnPostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryColumn\CommandPostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryColumn\Post;
use Yii;
use yii\db\ActiveQuery;
use yii\db\Connection;
use yii\db\Expression;
use yii\db\Query;

use function PHPStan\Testing\assertType;

function lists(?Connection $db): void
{
    assertType('list<int>', Post::find()->select('id')->column());
    assertType('list<int<1, max>|null>', Post::find()->select('author_id')->where(['id' => 1])->column());
    assertType("list<'draft'|'published'>", Post::find()->select(['status', 'id'])->column());
    assertType('list<int>', Post::find()->select('id')->emulateExecution()->COLUMN());
    assertType('list<int>', Post::find()->select('id')->indexBy('title')->indexBy(null)->column());
    assertType('list<int|null>', Post::find()->select('id')->rightJoin('author')->column());
    assertType('list<numeric-string>', Post::find()->select('id')->column(Yii::$app->stringify));
    assertType('list<int|numeric-string>', Post::find()->select('id')->column($db));
    assertType('list<int|null>', Post::find()->select('MAX(id)')->column());
    assertType('list<int<0, max>>', Post::find()->select('COUNT(*)')->groupBy('author_id')->column());
}

function listsOfUnknownValues(): void
{
    assertType('list', Post::find()->column());
    assertType('list', Post::find()->select('SIGN(id)')->column());
    assertType('list', Post::find()->select('is_pinned')->column());
}

/**
 * @param ActiveQuery<Post> $query
 */
function unknownKeys(ActiveQuery $query, Post $post, string $column, array $args, callable $callable): void
{
    assertType('array<int|null>', $query->select('id')->column());
    assertType('array<int|null>', $post->hasMany(Post::class, ['author_id' => 'id'])->select('id')->column());
    assertType('array<int>', Post::find()->select('id')->indexBy($column)->column());
    assertType('array<int>', Post::find()->select('id')->indexBy(...$args)->column());
    assertType('array<int>', Post::find()->select('id')->indexBy()->column());
    assertType('array<int>', Post::find()->select('id')->indexBy($callable)->column());
    assertType('array<string>', Post::find()->select(['title', 'status'])->indexBy('id')->column());
    assertType('array', Post::find()->select($column)->indexBy('id')->column());
    assertType('array', Post::find()->select('title')->addSelect('id')->indexBy('id')->column());
    assertType('array', Post::find()->select(new Expression('1'))->indexBy('id')->column());
    assertType('array', $query->column());
}

function indexedByColumn(): void
{
    assertType('array<int, string>', Post::find()->select('title')->indexBy('id')->column());
    assertType('array<int, string>', Post::find()->indexBy('id')->select(['title'])->column());
    assertType('array<int, int>', Post::find()->select('id')->indexBy('id')->column());
    assertType("array<'draft'|'published', int>", Post::find()->select('id')->indexBy('status')->column());
    assertType("array<''|int<1, max>, int<0, max>>", Post::find()
        ->select('COUNT(*)')
        ->groupBy('author_id')
        ->indexBy('author_id')
        ->column());
    assertType('array<string, int<0, max>>', Post::find()
        ->select('COUNT(*)')
        ->groupBy('title')
        ->indexBy('title')
        ->column());
    assertType('array<int, mixed>', Post::find()->indexBy('id')->column());
    assertType('array<int, mixed>', Post::find()->select([new Expression('1')])->indexBy('id')->column());
    assertType('array<string>', Post::find()->select('title')->indexBy('post.id')->column());
}

function indexedBySelectedColumn(): void
{
    assertType('array<int, string>', Post::find()->select(['title', 'id'])->indexBy('id')->column());
    assertType('array<int, string>', Post::find()->select('title, id')->indexBy('post.id')->column());
    assertType('array<int, string>', Post::find()->select(['title', 'key' => 'id'])->indexBy('key')->column());
    assertType('array<int, string>', Post::find()->select(['title', 'id AS key'])->indexBy('key')->column());
    assertType('array<string, int>', Post::find()->select(['key' => 'id', 'id' => 'title'])->indexBy('id')->column());
    assertType('array<int, mixed>', Post::find()->select(['title', new Expression('1'), 'id'])->indexBy('id')->column());

    // The column of the keys replaces the selected one of the same name
    assertType('array<int, int>', Post::find()->select(['id' => 'title'])->indexBy('id')->column());
}

function indexedByClosure(Closure $closure): void
{
    assertType('array<non-falsy-string, int>', Post::find()
        ->select('id')
        ->indexBy(static fn(array $row): string => 'post-' . $row['id'])
        ->column());
    assertType('array<int, string>', Post::find()
        ->select('title')
        ->indexBy(static fn(array $row): int => (int) $row['id'])
        ->column());
    assertType('array<int>', Post::find()->select('id')->indexBy($closure)->column());
}

function queryClasses(ActiveQuery $bare, CommandPostQuery $commandQuery, ColumnPostQuery $columnQuery): void
{
    assertType('array', $bare->select('id')->column());
    assertType('array', $commandQuery->select('id')->column());
    assertType('list<string>', $columnQuery->select('id')->column());
    assertType('array', (new Query())->select('id')->column());
}

function afterOpenHandlers(): void
{
    assertType('list<int>', Post::find()->select('id')->column(Yii::$app->afterOpen));
    assertType('array<int, string>', Post::find()->select('title')->indexBy('id')->column(Yii::$app->afterOpen));

    assertType('list<int|numeric-string>', Post::find()->select('id')->column(Yii::$app->afterOpenAttribute));
    assertType('array<int|numeric-string, string>', Post::find()->select('title')->indexBy('id')->column(Yii::$app->afterOpenAttribute));
}
