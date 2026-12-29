<?php

declare(strict_types=1);

namespace app\minMax;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMinMax\CommandPostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMinMax\MaxPostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMinMax\Post;
use Yii;
use yii\db\ActiveQuery;
use yii\db\Connection;
use yii\db\Query;

use function PHPStan\Testing\assertType;

/**
 * @param ActiveQuery<Post> $query
 */
function attributes(ActiveQuery $query): void
{
    assertType('int|null', Post::find()->max('id'));
    assertType('int|null', Post::find()->min('id'));
    assertType('int<1, max>|null', Post::find()->max('author_id'));
    assertType('string|null', Post::find()->min('title'));
    assertType('int|null', Post::find()->where(['title' => 'a'])->groupBy('title')->MAX('id'));
    assertType('int|null', $query->max('id'));
    assertType('int<0, max>|null', Post::find()->max('LENGTH(title)'));
}

function connections(?Connection $db): void
{
    assertType('int|null', Post::find()->max('id', null));
    assertType('numeric-string|null', Post::find()->max('id', Yii::$app->stringify));
    assertType('numeric-string|null', Post::find()->min(db: Yii::$app->stringify, q: 'id'));
    assertType('string|null', Post::find()->max('title', Yii::$app->stringify));
    assertType('int|numeric-string|null', Post::find()->max('id', $db));
    assertType('string|null', Post::find()->max('title', $db));
}

function unknownColumnsOfStrings(): void
{
    assertType('string|null', Post::find()->max('id + 1', Yii::$app->stringify));
    assertType('string|null', Post::find()->max('rating', Yii::$app->stringify));
}

/**
 * @param array{string} $args
 */
function unknownColumns(string $column, array $args): void
{
    assertType('mixed', Post::find()->max());
    assertType('mixed', Post::find()->max($column));
    assertType('mixed', Post::find()->max(...$args));
    assertType('mixed', Post::find()->max('id + 1'));
    assertType('mixed', Post::find()->max('id, title'));
    assertType('mixed', Post::find()->max('post.id'));
    assertType('mixed', Post::find()->max('undefined'));
    assertType('mixed', Post::find()->max('declared'));
    assertType('mixed', Post::find()->max('rating'));
}

/**
 * @param CommandPostQuery|MaxPostQuery $union
 */
function queryClasses(
    ActiveQuery $bare,
    CommandPostQuery $commandQuery,
    MaxPostQuery $maxQuery,
    ActiveQuery $union
): void {
    assertType('mixed', $bare->max('id'));
    assertType('mixed', $commandQuery->max('id'));
    assertType('int', $maxQuery->max('id'));
    assertType('int|null', $maxQuery->min('id'));
    assertType('mixed', $union->min('id'));
    assertType('mixed', (new Query())->max('id'));
}

function afterOpenHandlers(): void
{
    assertType('int|null', Post::find()->max('id', Yii::$app->afterOpen));
    assertType('int|null', Post::find()->min('id', Yii::$app->afterOpen));

    assertType('int|numeric-string|null', Post::find()->max('id', Yii::$app->afterOpenAttribute));
    assertType('int|numeric-string|null', Post::find()->min('id', Yii::$app->afterOpenAttribute));
}
