<?php

declare(strict_types=1);

namespace app\asarray\callbacks;

use Closure;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\Article;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

use function PHPStan\Testing\assertType;

function knownKeys(): void
{
    assertType(
        'array{id: int, author: mixed}|null',
        Article::find()->select('id')->with(['author' => static fn(ActiveQuery $query) => $query->select('id')])->asArray()->one()
    );
    assertType(
        'array{id: int, author: mixed}|null',
        Article::find()->select('id')->with(['author' => static function (ActiveQuery $query): void {
            $query->select('id');
            $query->andWhere(['id' => 1]);
        }])->asArray()->one()
    );
    assertType(
        'array{id: int, author: mixed}|null',
        Article::find()->select('id')->with(['author' => static fn(ActiveQuery $query) => $query->viaTable('link', ['id' => 'id'])])->asArray()->one()
    );
    assertType(
        'array{id: int, inversePosts: mixed}|null',
        Article::find()->select('id')->with('inversePosts')->asArray()->one()
    );
    assertType(
        'array{id: int, nestedPosts: mixed}|null',
        Article::find()->select('id')->with('nestedPosts')->asArray()->one()
    );
}

function unknownKeys(Closure $callback, string $method): void
{
    assertType(
        'array{id: int, author: mixed, ...<string, mixed>}|null',
        Article::find()->select('id')->with(['author' => static fn(ActiveQuery $query) => $query->andWhere('1')->via('tags')])->asArray()->one()
    );
    assertType(
        'array{id: int, author: mixed, ...<string, mixed>}|null',
        Article::find()->select('id')->with(['author' => static fn(?ActiveQuery $query) => $query?->via('tags')])->asArray()->one()
    );
    assertType(
        'array{id: int, author: mixed, ...<string, mixed>}|null',
        Article::find()->select('id')->with(['author' => static fn(ActiveQuery $query) => $query->$method('tags')])->asArray()->one()
    );
    assertType(
        'array{id: int, author: mixed, ...<string, mixed>}|null',
        Article::find()->select('id')->with(['author' => $callback])->asArray()->one()
    );

    $relations = ['author' => static fn(ActiveQuery $query) => $query->select('id')];
    assertType(
        'array{id: int, author: mixed, ...<string, mixed>}|null',
        Article::find()->select('id')->with($relations)->asArray()->one()
    );
    assertType(
        'array{id: int, tags: mixed, ...<string, mixed>}|null',
        Article::find()->select('id')->with(['tags' => static fn(ActiveQuery $query) => $query->select('id')])->asArray()->one()
    );
    assertType(
        'array{id: int, author: mixed, tableTags: array<array{id: int}>}|null',
        Article::find()->select('id')->with(['tableTags', 'author' => static fn(ActiveQuery $query) => $query->select('id')])->asArray()->one()
    );
    assertType(
        'array{id: mixed, author: mixed, ...<string, mixed>}|null',
        ActiveRecord::find()->select('id')->with('author')->asArray()->one()
    );
}
