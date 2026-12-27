<?php

declare(strict_types=1);

namespace app\asarray\relations;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\Article;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\OverridingArticle;
use Yii;
use yii\db\ActiveQuery;

use function PHPStan\Testing\assertType;

function plainRelations(): void
{
    assertType('array{id: int, author: array{id: numeric-string, name: string}|null}|null', Article::find()->select('id')->with('author')->asArray()->one());
    assertType('array{id: int, tags: array<array{id: int}>, ...<string, mixed>}|null', Article::find()->select('id')->with('tags')->asArray()->one());
    assertType('array{id: int, author: array{id: numeric-string, name: string}|null, tags: array<array{id: int}>, ...<string, mixed>}|null', Article::find()->select('id')->with('author', 'tags')->asArray()->one());
    assertType('array{id: int, author: array{id: numeric-string, name: string}|null, tags: array<array{id: int}>, ...<string, mixed>}|null', Article::find()->select('id')->with(['author', 'tags'])->asArray()->one());
    assertType('array{id: int, tags: array<array{id: int}>, author: array{id: numeric-string, name: string}|null, ...<string, mixed>}|null', Article::find()->select('id')->with('author')->with('tags')->asArray()->one());
    assertType('array{id: int, undocumented: array<array<string, mixed>>}|null', Article::find()->select('id')->with('undocumented')->asArray()->one());
    assertType('array{id: int, customPosts: array<array{id: int}>}|null', Article::find()->select('id')->with('customPosts')->asArray()->one());
    assertType(
        'array{id: int, tableTags: array<array{id: int}>}|null',
        Article::find()->select('id')->with('tableTags')->asArray()->one()
    );
    assertType('array{id: int}|null', Article::find()->select('id')->with([])->asArray()->one());
    assertType('array{id: int}|null', Article::find()->select('id')->with()->asArray()->one());
    assertType(
        'array{author: array{id: numeric-string, name: string}|null, id: int}|null',
        Article::find()->asArray()->with('author')->one()
    );
    assertType(
        'array{id: numeric-string, parent: array{author: int, id: int}|null}|null',
        Article::find()->select('id')->with('parent')->asArray()->one(Yii::$app->stringify)
    );
}

function customizedRelations(): void
{
    assertType('array{id: int, tags: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with(['tags' => static fn(ActiveQuery $query) => $query->select('id')])->asArray()->one());
    assertType('array{id: int, tags: mixed, author: array{id: numeric-string, name: string}|null, ...<string, mixed>}|null', Article::find()->select('id')->with(['author', 'tags' => static fn(ActiveQuery $query) => $query->select('id')])->asArray()->one());
}

function nestedRelations(): void
{
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string, tag: array{id: int}|null}|null}|null',
        Article::find()->select('id')->with('author.tag')->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string, tag: array{id: int}|null}|null}|null',
        Article::find()->select('id')->with('author', 'author.tag')->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string, tag: array{id: int}|null}|null}|null',
        Article::find()->select('id')->with('author.tag')->with(['author'])->asArray()->one()
    );
    assertType(
        'array{id: int, parent: array{author: int, id: int, parent: array{author: int, id: int, tags: array<array{id: int}>, ...<string, mixed>}|null}|null}|null',
        Article::find()->select('id')->with('parent.parent.tags')->asArray()->one()
    );
    assertType(
        'array{id: int, parent: array{author: array{id: numeric-string, name: string, tag: array{id: int}|null}|null, id: int, tags: array<array{id: int}>, ...<string, mixed>}|null}|null',
        Article::find()->select('id')->with('parent.tags', 'parent.author.tag')->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string, tag: mixed}|null}|null',
        Article::find()->select('id')->with(['author.tag' => static fn(ActiveQuery $query) => $query->select('id')])->asArray()->one()
    );
    assertType(
        'array{id: int, author: mixed}|null',
        Article::find()->select('id')->with(['author' => static fn(ActiveQuery $query) => $query->select('id'), 'author.tag'])->asArray()->one()
    );
    assertType(
        'array{id: int, selectedTags: mixed}|null',
        Article::find()->select('id')->with('selectedTags.any')->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string, undefined: mixed, ...<string, mixed>}|null}|null',
        Article::find()->select('id')->with('author.undefined')->asArray()->one()
    );
}

function unknownGetters(): void
{
    assertType('array{id: int, selectedTags: mixed}|null', Article::find()->select('id')->with('selectedTags')->asArray()->one());
    assertType('array{id: int, latestPosts: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('latestPosts')->asArray()->one());
    assertType('array{id: int, populated: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('populated')->asArray()->one());
    assertType('array{id: int, unknown: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('unknown')->asArray()->one());
    assertType('array{id: int, dynamic: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('dynamic')->asArray()->one());
    assertType('array{id: int, noClass: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('noClass')->asArray()->one());
    assertType('array{id: int, found: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('found')->asArray()->one());
    assertType('array{id: int, foreign: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('foreign')->asArray()->one());
    assertType('array{id: int, defaultWith: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('defaultWith')->asArray()->one());
    assertType('array{id: int, other: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('other')->asArray()->one());
    assertType('array{id: int, conditional: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('conditional')->asArray()->one());
    assertType('array{id: int, undefined: mixed, ...<string, mixed>}|null', Article::find()->select('id')->with('undefined')->asArray()->one());
    assertType('array{id: int, tag: mixed, ...<string, mixed>}|null', OverridingArticle::find()->select('id')->with('tag')->asArray()->one());
}

/**
 * @param array{0: 'author', 1?: 'tags'} $optional
 * @param array{0: 'author', ...<int, string>} $unsealed
 * @param list<string> $list
 */
function unknownRelations(string $name, array $optional, array $unsealed, array $list): void
{
    assertType('array<string, mixed>|null', Article::find()->select('id')->with($name)->asArray()->one());
    assertType('array<string, mixed>|null', Article::find()->select('id')->with('author', $name)->asArray()->one());
    assertType('array<string, mixed>|null', Article::find()->select('id')->with([$name])->asArray()->one());
    assertType('array<string, mixed>|null', Article::find()->select('id')->with($optional)->asArray()->one());
    assertType('array<string, mixed>|null', Article::find()->select('id')->with($unsealed)->asArray()->one());
    assertType('array<string, mixed>|null', Article::find()->select('id')->with($list)->asArray()->one());
    assertType('array<string, mixed>|null', Article::find()->select('id')->with(...$list)->asArray()->one());
}
