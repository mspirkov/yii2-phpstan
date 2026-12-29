<?php

declare(strict_types=1);

namespace app\scalar;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar\CommandPostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar\CustomFindPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar\Finder;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar\Post;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar\PostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar\ScalarPostQuery;
use Yii;
use yii\db\ActiveQuery;
use yii\db\Connection;
use yii\db\Expression;
use yii\db\Query;

use function PHPStan\Testing\assertType;

function attributes(): void
{
    assertType('int|false', Post::find()->select('id')->scalar());
    assertType('int<1, max>|false|null', Post::find()->select('author_id')->scalar());
    assertType('string|false', Post::find()->select('title')->scalar());
    assertType("'draft'|'published'|false", Post::find()->select('status')->scalar());
}

/**
 * @param array{0: 'id', 1?: 'title'} $optionalSecond
 */
function selects(array $optionalSecond): void
{
    assertType('int|false', Post::find()->select(' id , title')->scalar());
    assertType('int|false', Post::find()->select(['id', 'title'])->scalar());
    assertType('int|false', Post::find()->select(['name' => 'id'])->scalar());
    assertType('int|false', Post::find()->select('id', 'DISTINCT')->scalar());
    assertType('int|false', Post::find()->select('id title')->scalar());
    assertType('int|false', Post::find()->select('title')->select('id')->scalar());
    assertType('int|false', Post::find()->select($optionalSecond)->scalar());
}

function functions(): void
{
    assertType('int|false|null', Post::find()->select('MAX(id)')->scalar());
    assertType('int|false|null', Post::find()->select(['MAX(id) AS max'])->scalar());
    assertType('int|false', Post::find()->select('MAX(id)')->groupBy('title')->scalar());
    assertType('int<0, max>|false', Post::find()->select('COUNT(*) total, title')->scalar());
    assertType('int<0, max>|false|null', Post::find()->select('COUNT(*)')->emulateExecution()->scalar());
    assertType('numeric-string|false', Post::find()->select('COUNT(*)')->scalar(Yii::$app->stringify));
    assertType('int|numeric-string|false', Post::find()->select(['total' => 'COALESCE(SUM(id), 0)'])->scalar());
}

function chains(Post $post, PostQuery $query): void
{
    assertType('int|false', Post::find()->select('id')->where(['title' => 'a'])->orderBy('id')->limit(1)->scalar());
    assertType('int|false|null', Post::find()->from('post')->select('id')->SCALAR());
    assertType('int|false|null', $query->titles()->select('id')->scalar());
    assertType('int|false|null', $post->hasMany(Post::class, ['author_id' => 'id'])->select('id')->scalar());
}

function connections(?Connection $db): void
{
    assertType('int|false', Post::find()->select('id')->scalar(null));
    assertType('numeric-string|false', Post::find()->select('id')->scalar(Yii::$app->stringify));
    assertType('string|false', Post::find()->select('title')->scalar(Yii::$app->stringify));
    assertType('int|numeric-string|false', Post::find()->select('id')->scalar($db));
    assertType('string|false', Post::find()->select('title')->scalar($db));
}

/**
 * @param ActiveQuery<Post> $query
 * @param class-string<Post> $class
 */
function emulatedExecution(ActiveQuery $query, string $class): void
{
    assertType('int|false', CustomFindPost::find()->select('id')->scalar());
    assertType('int|false', CustomFindPost::find()->latest()->select('id')->scalar());
    assertType('int|false|null', Post::find()->select('id')->emulateExecution()->scalar());
    assertType('int|false|null', Post::find()->emulateExecution()->select('id')->scalar());
    assertType('int|false|null', $query->select('id')->scalar());
    assertType('int|false|null', $class::find()->select('id')->scalar());
    assertType('int|false|null', Post::findBySql('SELECT 1')->select('id')->scalar());
    assertType('int|false|null', Finder::find()->select('id')->scalar());
}

/**
 * @param array{'author'} $args
 */
function joins(array $args): void
{
    assertType('int|false', Post::find()->leftJoin('author')->innerJoin('tag')->select('id')->scalar());
    assertType('int|false', Post::find()->joinWith('author')->joinWith('tags', false)->select('id')->scalar());
    assertType('int|false|null', Post::find()->joinWith('author', true, 'RIGHT JOIN')->select('id')->scalar());
    assertType('int|false|null', Post::find()->joinWith('author', joinType: 'RIGHT JOIN')->select('id')->scalar());
    assertType('int|false|null', Post::find()->rightJoin('author')->select('id')->scalar());
    assertType('int|false|null', Post::find()->join('FULL JOIN', 'author')->select('id')->scalar());
    assertType('int|false', Post::find()->joinWith('author', eagerLoading: false)->select('id')->scalar());
    assertType('int|false|null', Post::find()->joinWith(...$args)->select('id')->scalar());
}

function unknownColumnsOfStrings(): void
{
    assertType('string|false|null', Post::find()->scalar(Yii::$app->stringify));
    assertType('string|false|null', Post::find()->select('SIGN(id)')->scalar(Yii::$app->stringify));
    assertType('string|false', Post::find()->select('is_pinned')->scalar(Yii::$app->stringify));
}

/**
 * @param array{0?: 'id', 1?: 'title'} $optionalFirst
 * @param 'id'|'title' $union
 * @param 'id'|null $nullable
 * @param array{string} $args
 */
function unknownColumns(
    string $column,
    array $optionalFirst,
    string $union,
    ?string $nullable,
    array $args,
    Post $post,
    PostQuery $query
): void {
    assertType('int|string|false|null', Post::find()->scalar());
    assertType('int|string|false|null', $post->hasMany(Post::class, ['author_id' => 'id'])->scalar());
    assertType('int|string|false|null', Post::find()->select('')->scalar());
    assertType('int|string|false|null', Post::find()->select([])->scalar());
    assertType('int|string|false|null', Post::find()->select('SIGN(id)')->scalar());
    assertType('int|string|false|null', Post::find()->select('post.id')->scalar());
    assertType('int|string|false|null', Post::find()->select(['id, title'])->scalar());
    assertType('int|string|false|null', Post::find()->select(new Expression('id'))->scalar());
    assertType('int|string|false|null', Post::find()->select(['id' => new Expression('1')])->scalar());
    assertType('int|string|false|null', Post::find()->select($column)->scalar());
    assertType('int|string|false|null', Post::find()->select($optionalFirst)->scalar());
    assertType('int|string|false|null', Post::find()->select($union)->scalar());
    assertType('int|string|false|null', Post::find()->select($nullable)->scalar());
    assertType('int|string|false|null', Post::find()->select(...$args)->scalar());
    assertType('int|string|false|null', Post::find()->select(option: 'DISTINCT', columns: 'id')->scalar());
    assertType('int|string|false|null', Post::find()->select('id')->addSelect(['id' => 'title'])->scalar());
    assertType('int|string|false|null', Post::find()->select('id')->from('author')->scalar());
    assertType('int|string|false|null', Post::find()->select('id')->union('SELECT title FROM post')->scalar());
    assertType('int|string|false|null', $query->select('id')->titles()->scalar());
    assertType('int|false|null', $query->select('id')->andWhere(['id' => 1])->scalar());
}

function unknownTypes(): void
{
    assertType('int|string|false|null', Post::find()->select('undefined')->scalar());
    assertType('int|string|false|null', Post::find()->select('declared')->scalar());
    assertType('int|string|false|null', Post::find()->select('is_pinned')->scalar());
    assertType('int|string|false|null', Post::find()->select('external_id')->scalar());
}

/**
 * @param CommandPostQuery|PostQuery $union
 */
function queryClasses(
    ActiveQuery $bare,
    CommandPostQuery $commandQuery,
    ScalarPostQuery $scalarQuery,
    ActiveQuery $union
): void {
    assertType('int|string|false|null', $bare->select('id')->scalar());
    assertType('int|string|false|null', $commandQuery->select('id')->scalar());
    assertType('string', $scalarQuery->select('id')->scalar());
    assertType('int|string|false|null', $union->select('id')->scalar());
    assertType('int|string|false|null', (new Query())->select('id')->scalar());
}

function afterOpenHandlers(): void
{
    assertType('int|false', Post::find()->select('id')->scalar(Yii::$app->afterOpen));
    assertType('int<0, max>|false', Post::find()->select('COUNT(*)')->scalar(Yii::$app->afterOpen));

    assertType('int|numeric-string|false', Post::find()->select('id')->scalar(Yii::$app->afterOpenAttribute));
    assertType('int<0, max>|numeric-string|false', Post::find()->select('COUNT(*)')->scalar(Yii::$app->afterOpenAttribute));
}
