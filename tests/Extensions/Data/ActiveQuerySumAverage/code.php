<?php

declare(strict_types=1);

namespace app\sumAverage;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQuerySumAverage\CommandPostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQuerySumAverage\Post;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQuerySumAverage\SumPostQuery;
use Yii;
use yii\db\ActiveQuery;
use yii\db\Connection;
use yii\db\Query;

use function PHPStan\Testing\assertType;

function attributes(): void
{
    assertType('int|numeric-string|null', Post::find()->sum('id'));
    assertType('int|numeric-string|null', Post::find()->sum('author_id'));
    assertType('float|string|null', Post::find()->sum('price'));
    assertType('float|string|null', Post::find()->sum('rating'));
    assertType('numeric-string|null', Post::find()->average('id'));
    assertType('numeric-string|null', Post::find()->average('author_id'));
    assertType('float|string|null', Post::find()->average('price'));
    assertType('float|string|null', Post::find()->average('rating'));
    assertType('int|numeric-string|null', Post::find()->sum('LENGTH(title)'));
    assertType('numeric-string|null', Post::find()->average('LENGTH(title)'));
    assertType('float|string|null', Post::find()->sum('COALESCE(price, 0)'));
    assertType('float|string|null', Post::find()->average('COALESCE(rating, 0)'));
}

/**
 * @param ActiveQuery<Post> $query
 */
function emulatedExecution(ActiveQuery $query): void
{
    assertType('int|numeric-string|null', $query->sum('id'));
    assertType('0|numeric-string|null', $query->average('id'));
    assertType('0|float|string|null', $query->sum('price'));
    assertType('0|numeric-string|null', $query->sum('id', Yii::$app->stringify));
    assertType('0|numeric-string|null', Post::find()->emulateExecution()->average('id'));
}

function connections(?Connection $db): void
{
    assertType('numeric-string|null', Post::find()->sum('id', Yii::$app->stringify));
    assertType('numeric-string|null', Post::find()->average('id', Yii::$app->stringify));
    assertType('string|null', Post::find()->sum('price', Yii::$app->stringify));
    assertType('string|null', Post::find()->average('rating', Yii::$app->stringify));
    assertType('string|null', Post::find()->sum('id + 1', Yii::$app->stringify));
    assertType('numeric-string|null', Post::find()->sum('id', Yii::$app->mysql));
    assertType('numeric-string|null', Post::find()->average('id', Yii::$app->mysql));
    assertType('float|string|null', Post::find()->sum('price', Yii::$app->mysql));
    assertType('int|numeric-string|null', Post::find()->sum('id', $db));
    assertType('int|numeric-string|null', Post::find()->average('id', $db));
    assertType('float|string|null', Post::find()->sum('price', $db));
}

function unknownTypes(): void
{
    assertType('mixed', Post::find()->sum());
    assertType('mixed', Post::find()->sum('id + 1'));
    assertType('mixed', Post::find()->average('undefined'));
    assertType('mixed', Post::find()->sum('is_pinned'));
}

/**
 * @param CommandPostQuery|SumPostQuery $union
 */
function queryClasses(CommandPostQuery $commandQuery, SumPostQuery $sumQuery, ActiveQuery $union): void
{
    assertType('mixed', $commandQuery->sum('id'));
    assertType('int', $sumQuery->sum('id'));
    assertType('0|numeric-string|null', $sumQuery->average('id'));
    assertType('mixed', $union->average('id'));
    assertType('mixed', (new Query())->sum('id'));
}

function afterOpenHandlers(): void
{
    assertType('int|numeric-string|null', Post::find()->sum('id', Yii::$app->afterOpen));
    assertType('numeric-string|null', Post::find()->average('id', Yii::$app->afterOpen));

    assertType('int|numeric-string|null', Post::find()->sum('id', Yii::$app->afterOpenAttribute));
    assertType('int|numeric-string|null', Post::find()->average('id', Yii::$app->afterOpenAttribute));
}
