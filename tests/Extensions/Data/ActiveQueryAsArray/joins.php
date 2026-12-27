<?php

declare(strict_types=1);

namespace app\asarray\joins;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\Article;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\CustomFindPost;
use yii\db\ActiveQuery;
use yii\db\Expression;
use yii\db\Query;

use function PHPStan\Testing\assertType;

function allColumns(): void
{
    assertType(
        'array{author: int, id: int}|null',
        Article::find()->leftJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array{author: int, id: int}|null',
        Article::find()->innerJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array{author: int, id: int}|null',
        Article::find()->alias('a')->innerJoin('author', 'author.id = a.author')->where(['author.name' => 'x'])->asArray()->one()
    );
    assertType(
        'array{author: int|null, id: int|null}|null',
        Article::find()->rightJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array{author: int|null, id: int|null}|null',
        Article::find()->join('FULL JOIN', 'author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array{author: int|null, id: int|null}|null',
        Article::find()->leftJoin('author', 'author.id = article.author')->rightJoin('tag')->asArray()->one()
    );
}

function selectedColumns(): void
{
    assertType(
        'array{id: int}|null',
        Article::find()->select('id')->leftJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array{id: int}|null',
        Article::find()->leftJoin('author', 'author.id = article.author')->select(['id'])->asArray()->one()
    );
    assertType(
        'array{id: int|null}|null',
        Article::find()->select('id')->rightJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array{id: mixed, name: mixed}|null',
        Article::find()->select(['article.id', 'author.name'])->innerJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array{id: mixed, name: mixed}|null',
        Article::find()->alias('a')->select('a.id, author.name')->innerJoin('author', 'author.id = a.author')->asArray()->one()
    );
    assertType(
        'array{id: int, authorName: mixed}|null',
        Article::find()->select(['id', 'authorName' => 'author.name'])->leftJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array{id: int, authorName: mixed}|null',
        Article::find()->select(['id', 'author.name AS authorName'])->leftJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array{id: int, name: mixed}|null',
        Article::find()->select(['id', 'name'])->leftJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('article.*')->leftJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select(['article.*', 'author.name'])->leftJoin('author', 'author.id = article.author')->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('*')->leftJoin('author', 'author.id = article.author')->asArray()->one()
    );
}

function joinedRelations(): void
{
    assertType(
        'array{author: array{id: numeric-string, name: string}|null, id: int}|null',
        Article::find()->joinWith('author')->asArray()->one()
    );
    assertType(
        'array{author: array{id: numeric-string, name: string}|null, id: int}|null',
        Article::find()->innerJoinWith('author')->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string}|null}|null',
        Article::find()->select('id')->joinWith(['author'])->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string}|null, tableTags: array<array{id: int}>}|null',
        Article::find()->select('id')->joinWith(['author', 'tableTags'])->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string}|null, tableTags: array<array{id: int}>}|null',
        Article::find()->select('id')->with('author')->joinWith('tableTags')->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string}|null, tableTags: array<array{id: int}>}|null',
        Article::find()->select('id')->joinWith('tableTags')->innerJoinWith('author')->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string, tag: array{id: int}|null}|null}|null',
        Article::find()->select('id')->joinWith('author.tag')->asArray()->one()
    );
    assertType(
        'array{id: int, tags: array<array{id: int}>, ...<string, mixed>}|null',
        Article::find()->select('id')->joinWith('tags')->asArray()->one()
    );
    assertType(
        'array{id: int, author: mixed}|null',
        Article::find()->select('id')->joinWith(['author' => static fn(ActiveQuery $query) => $query->andWhere(['id' => 1])])->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string}|null}|null',
        Article::find()->select('id')->leftJoin('tag')->with('author')->asArray()->one()
    );
    assertType(
        'array{id: int|null, author: array{id: numeric-string, name: string}|null}|null',
        Article::find()->select('id')->rightJoin('tag')->with('author')->asArray()->one()
    );
}

function aliasedRelations(): void
{
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string}|null}|null',
        Article::find()->select('id')->joinWith('author a')->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string}|null}|null',
        Article::find()->select('id')->joinWith(['author AS a'])->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string, tag: array{id: int}|null}|null}|null',
        Article::find()->select('id')->joinWith('author.tag t')->asArray()->one()
    );
    assertType(
        'array{id: int, author: mixed}|null',
        Article::find()->select('id')->joinWith(['author a' => static fn(ActiveQuery $query) => $query->andWhere(['id' => 1])])->asArray()->one()
    );
}

function joinTypes(): void
{
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string}|null}|null',
        Article::find()->select('id')->joinWith('author', true)->asArray()->one()
    );
    assertType(
        'array{id: int|null, author: array{id: numeric-string, name: string}|null}|null',
        Article::find()->select('id')->joinWith('author', true, 'RIGHT JOIN')->asArray()->one()
    );
    assertType(
        'array{id: int|null, author: array{id: numeric-string, name: string}|null}|null',
        Article::find()->select('id')->joinWith('author', joinType: 'RIGHT JOIN')->asArray()->one()
    );
}

function eagerLoading(): void
{
    assertType(
        'array{author: int, id: int}|null',
        Article::find()->joinWith('author', false)->asArray()->one()
    );
    assertType(
        'array{author: int, id: int}|null',
        Article::find()->innerJoinWith('author', false)->asArray()->one()
    );
    assertType(
        'array{author: int, id: int}|null',
        Article::find()->joinWith('author', eagerLoading: false)->asArray()->one()
    );
    assertType(
        'array{id: int}|null',
        Article::find()->select('id')->joinWith(['author', 'tableTags'], [])->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string}|null}|null',
        Article::find()->select('id')->joinWith(['author a', 'tableTags'], ['author'])->asArray()->one()
    );
    assertType(
        'array{id: int|null}|null',
        Article::find()->select('id')->joinWith('author', false, 'RIGHT JOIN')->asArray()->one()
    );
    assertType(
        'array{id: int, author: array{id: numeric-string, name: string}|null}|null',
        Article::find()->select('id')->with('author')->joinWith('author', false)->asArray()->one()
    );
}

/**
 * @param list<string> $list
 * @param array{0: 'author', 1?: 'tags'} $optional
 * @param array{'author'} $args
 */
function unknownJoinedRelations(string $name, bool $flag, array $list, array $optional, array $args): void
{
    assertType(
        'array{id: int}|null',
        Article::find()->select('id')->joinWith($name, false)->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('id')->joinWith($name)->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('id')->joinWith([$name])->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('id')->joinWith('author', $flag)->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('id')->joinWith('author', $list)->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('id')->joinWith('author', $optional)->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('id')->joinWith(...$args)->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('id')->joinWith(with: 'author')->asArray()->one()
    );
}

function aggregates(): void
{
    assertType(
        'array{author: int, total: int<0, max>}|null',
        Article::find()->select(['author', 'total' => 'COUNT(*)'])->groupBy('author')->having('COUNT(*) > 1')->asArray()->one()
    );
    assertType(
        'array{author: int, total: int<0, max>}|null',
        Article::find()->select(['author', 'COUNT(tag.id) AS total'])->leftJoin('tag')->groupBy('author')->asArray()->one()
    );
    assertType(
        'array{id: int, total: mixed}|null',
        Article::find()->select(['id', 'total' => (new Query())->select('COUNT(*)')->from('tag')])->asArray()->one()
    );
    assertType(
        'array{id: int, total: mixed}|null',
        Article::find()->select(['id', 'total' => new Expression('COUNT(*)')])->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select(['author', 'COUNT(*)'])->groupBy('author')->asArray()->one()
    );
    assertType(
        'array{author: int}|null',
        Article::find()->select('author', 'DISTINCT')->orderBy('author')->asArray()->one()
    );
    assertType(
        'array{author: int}|null',
        Article::find()->select('author')->distinct()->offset(1)->limit(5)->asArray()->one()
    );
}

function otherTables(): void
{
    assertType(
        'array<string, mixed>|null',
        Article::find()->from(['a' => 'article'])->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('id')->union((new Query())->select('id')->from('tag'))->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->withQuery((new Query())->from('tag'), 'tags')->select('id')->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        Article::find()->select('id')->addSelect('author.name')->leftJoin('author', 'author.id = article.author')->asArray()->one()
    );
}

function collections(): void
{
    assertType(
        'array<array{author: int, id: int}>',
        Article::find()->leftJoin('author', 'author.id = article.author')->indexBy('id')->asArray()->all()
    );
    assertType(
        'array<array{id: int|null}>',
        Article::find()->select('id')->rightJoin('author', 'author.id = article.author')->asArray()->all()
    );
    assertType(
        'array<array{id: mixed, name: mixed}>',
        Article::find()->select(['article.id', 'author.name'])->innerJoin('author', 'author.id = article.author')->asArray()->all()
    );
    assertType(
        'array<array{author: array{id: numeric-string, name: string}|null, id: int}>',
        Article::find()->joinWith('author')->asArray()->all()
    );
}

function queryClasses(): void
{
    assertType(
        'array{id: int}|null',
        CustomFindPost::find()->leftJoin('author')->asArray()->one()
    );
    assertType(
        'array{id: int|null}|null',
        CustomFindPost::find()->select('id')->rightJoin('author')->asArray()->one()
    );
    assertType(
        'array{id: int, author: mixed, ...<string, mixed>}|null',
        CustomFindPost::find()->joinWith('author')->asArray()->one()
    );
    assertType(
        'array<string, mixed>|null',
        CustomFindPost::find()->latest()->leftJoin('author')->select('id')->asArray()->one()
    );
}
