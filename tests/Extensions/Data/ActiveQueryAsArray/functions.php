<?php

declare(strict_types=1);

namespace app\asarray\functions;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\Post;
use Yii;
use yii\db\Connection;
use yii\db\Expression;

use function PHPStan\Testing\assertType;

function aggregates(): void
{
    assertType('array{x: int<0, max>}|null', Post::find()->select(['x' => 'COUNT(DISTINCT id)'])->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'min(DISTINCT id)'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'MAX(status)'])->asArray()->one());
    assertType('array{x: int<0, max>|null}|null', Post::find()->select(['x' => 'MAX(LENGTH(status))'])->asArray()->one());
    assertType('array{x: int|numeric-string|null}|null', Post::find()->select(['x' => 'SUM(id)'])->asArray()->one());
    assertType('array{x: numeric-string|null}|null', Post::find()->select(['x' => 'AVG(id)'])->asArray()->one());
    assertType('array{x: float|string|null}|null', Post::find()->select(['x' => 'SUM(status)'])->asArray()->one());
    assertType('array{x: int|numeric-string|null}|null', Post::find()->select(['x' => 'SUM(IF(id > 5, 1, 0))'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'GROUP_CONCAT(status)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'MAX(id, 5)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'SUM(is_pinned)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'MAX(author.id)'])->asArray()->one());
    assertType('array{x: float|string|null}|null', Post::find()->select(['x' => 'SUM(COALESCE(status, 0))'])->asArray()->one());
    assertType('array{x: float|string|null}|null', Post::find()->select(['x' => 'AVG(IF(id > 5, status, 0))'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'SUM(COALESCE(is_pinned, 0))'])->asArray()->one());
}

function groups(): void
{
    assertType('array{x: int}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy('status')->asArray()->one());
    assertType('array{x: int}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy(['status'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'MAX(title)'])->groupBy('status')->asArray()->one());
    assertType('array{x: int|numeric-string}|null', Post::find()->select(['x' => 'SUM(id)'])->groupBy('status')->asArray()->one());
    assertType('array{x: string}|null', Post::find()->select(['x' => "GROUP_CONCAT(DISTINCT status ORDER BY status SEPARATOR ', ')"])->groupBy('status')->asArray()->one());
    assertType('array{x: string}|null', Post::find()->select(['x' => "STRING_AGG(status, ',')"])->groupBy('status')->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'GROUP_CONCAT(title)'])->groupBy('status')->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy('status')->rightJoin('author')->asArray()->one());
    assertType('array{x: int<0, max>}|null', Post::find()->select(['x' => 'COUNT(id)'])->groupBy('status')->rightJoin('author')->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy('')->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy([])->asArray()->one());
    assertType('array{x: int}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy('DATE(status)')->asArray()->one());
    assertType('array{x: int}|null', Post::find()->select(['x' => 'MAX(id)'])->addGroupBy('status')->asArray()->one());
    assertType('array{x: int}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy('status')->addGroupBy(['title'])->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy('ROLLUP(status)')->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy(['CUBE(status)'])->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy('status')->addGroupBy('title WITH ROLLUP')->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy([new Expression('status WITH ROLLUP')])->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->addGroupBy('status')->groupBy(null)->asArray()->one());
}

function strings(): void
{
    assertType('array{x: string}|null', Post::find()->select(['x' => 'UPPER(status)'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'LOWER(title)'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'CONCAT(status, title)'])->asArray()->one());
    assertType('array{x: string}|null', Post::find()->select(['x' => "CONCAT(status, ' (', id, ')')"])->asArray()->one());
    assertType('array{x: string}|null', Post::find()->select(['x' => "CONCAT_WS(' ', status, title)"])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'CONCAT_WS(title, status)'])->asArray()->one());
    assertType('array{x: string}|null', Post::find()->select(['x' => 'SUBSTRING(status, 1, 3)'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'TRIM(LEADING 0 FROM status)'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => "LPAD(status, 5, '0')"])->asArray()->one());
    assertType('array{x: int<0, max>}|null', Post::find()->select(['x' => 'LENGTH(status)'])->asArray()->one());
    assertType('array{x: int<0, max>|null}|null', Post::find()->select(['x' => 'CHAR_LENGTH(title)'])->asArray()->one());
    assertType('array{x: int<0, max>}|null', Post::find()->select(['x' => 'LENGTH([[status]])'])->asArray()->one());
    assertType('array{x: int<0, max>}|null', Post::find()->select(['x' => 'LENGTH(`status`)'])->asArray()->one());
    assertType('array{x: string}|null', Post::find()->select(['x' => 'SUBSTRING(status, id)'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'SUBSTRING(title, 1, 3)'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => "SUBSTRING(status, '^[a-z]+')"])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'SUBSTRING(status FROM 2)'])->asArray()->one());
    assertType('array{x: string}|null', Post::find()->select(['x' => 'SUBSTR(status, 2)'])->asArray()->one());
}

function dates(): void
{
    assertType('array{x: string}|null', Post::find()->select(['x' => 'NOW()'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => "DATE_FORMAT(status, '%Y')"])->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'YEAR(status)'])->asArray()->one());
}

function choices(): void
{
    assertType('array{x: string}|null', Post::find()->select(['x' => "COALESCE(title, 'none')"])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'IFNULL(title, title)'])->asArray()->one());
    assertType('array{x: int|numeric-string}|null', Post::find()->select(['x' => 'COALESCE(SUM(id), 0)'])->asArray()->one());
    assertType('array{x: numeric-string}|null', Post::find()->select(['x' => 'COALESCE(AVG(id), 0)'])->asArray()->one());
    assertType('array{x: int|string}|null', Post::find()->select(['x' => "COALESCE(id, 'none')"])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'COALESCE(is_pinned, 0)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'COALESCE()'])->asArray()->one());
    assertType('array{x: 0|1}|null', Post::find()->select(['x' => 'IF(id > 5, 1, 0)'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => "IF(id IN (1, 2), title, '')"])->asArray()->one());
    assertType('array{x: int}|null', Post::find()->select(['x' => 'GREATEST(id, -1)'])->asArray()->one());
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'LEAST(status, title)'])->asArray()->one());
    assertType('array{x: int}|null', Post::find()->select(['x' => 'ABS(id)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'ABS(status)'])->asArray()->one());
}

function unknownExpressions(): void
{
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'COUNT(id) + COUNT(title)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'SUM(id) OVER (PARTITION BY status)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => '(SELECT 1)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'id + 1'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'SIGN(id)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'main.my_function(id)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'COUNT(id'])->asArray()->one());
}

/**
 * @param array{'status'} $args
 */
function unknownGroups(string $column, array $args): void
{
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy($column)->asArray()->one());
    assertType('array{x: int|null}|null', Post::find()->select(['x' => 'MAX(id)'])->groupBy(...$args)->asArray()->one());
}

function connections(Connection $db): void
{
    assertType('array{x: numeric-string}|null', Post::find()->select(['x' => 'COUNT(*)'])->asArray()->one(Yii::$app->stringify));
    assertType('array{x: numeric-string|null}|null', Post::find()->select(['x' => 'SUM(id)'])->asArray()->one(Yii::$app->stringify));
    assertType('array{x: numeric-string}|null', Post::find()->select(['x' => 'COALESCE(SUM(id), 0)'])->asArray()->one(Yii::$app->stringify));
    assertType('array{x: string}|null', Post::find()->select(['x' => 'COALESCE(is_pinned, 0)'])->asArray()->one(Yii::$app->stringify));
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'SIGN(id)'])->asArray()->one(Yii::$app->stringify));
    assertType('array{x: int<0, max>|numeric-string}|null', Post::find()->select(['x' => 'COUNT(*)'])->asArray()->one($db));
    assertType('array{x: int|numeric-string|null}|null', Post::find()->select(['x' => 'AVG(id)'])->asArray()->one($db));
    assertType('array{x: string|null}|null', Post::find()->select(['x' => 'SUM(COALESCE(status, 0))'])->asArray()->one(Yii::$app->stringify));
}

function sumsInMysql(): void
{
    assertType('array{x: numeric-string|null}|null', Post::find()->select(['x' => 'SUM(id)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: numeric-string}|null', Post::find()->select(['x' => 'COALESCE(SUM(id), 0)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: numeric-string|null}|null', Post::find()->select(['x' => 'ROUND(SUM(id))'])->asArray()->one(Yii::$app->mysql));
}

function roundingInMysql(): void
{
    assertType('array{x: int}|null', Post::find()->select(['x' => 'ROUND(id)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: int}|null', Post::find()->select(['x' => 'ROUND(id, -1)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: int<0, max>}|null', Post::find()->select(['x' => 'LENGTH(status)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: int}|null', Post::find()->select(['x' => 'CEIL(id)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: int}|null', Post::find()->select(['x' => 'FLOOR(LENGTH(status))'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: numeric-string|null}|null', Post::find()->select(['x' => 'ROUND(AVG(id), 2)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: int|numeric-string|null}|null', Post::find()->select(['x' => 'CEILING(AVG(id))'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: float|numeric-string}|null', Post::find()->select(['x' => 'ROUND(status)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: float|numeric-string|null}|null', Post::find()->select(['x' => 'ROUND(title)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: float|int|numeric-string}|null', Post::find()->select(['x' => 'FLOOR(status)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'ROUND(is_pinned)'])->asArray()->one(Yii::$app->mysql));
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'ROUND()'])->asArray()->one(Yii::$app->mysql));
}

function roundingInPgsql(): void
{
    assertType('array{x: float|numeric-string}|null', Post::find()->select(['x' => 'ROUND(id)'])->asArray()->one());
    assertType('array{x: numeric-string}|null', Post::find()->select(['x' => 'ROUND(id, 2)'])->asArray()->one());
    assertType('array{x: numeric-string|null}|null', Post::find()->select(['x' => 'ROUND(AVG(id), 2)'])->asArray()->one());
    assertType('array{x: numeric-string|null}|null', Post::find()->select(['x' => 'CEIL(AVG(id))'])->asArray()->one());
    assertType('array{x: float|numeric-string|null}|null', Post::find()->select(['x' => 'ROUND(SUM(id))'])->asArray()->one());
    assertType('array{x: float|string}|null', Post::find()->select(['x' => 'ROUND(status)'])->asArray()->one());
    assertType('array{x: string}|null', Post::find()->select(['x' => 'ROUND(status, 2)'])->asArray()->one());
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'ROUND(is_pinned)'])->asArray()->one());

    if (PHP_VERSION_ID >= 80400) {
        assertType('array{x: float}|null', Post::find()->select(['x' => 'ROUND(id)'])->asArray()->one());
        assertType('array{x: float|string}|null', Post::find()->select(['x' => 'ROUND(status)'])->asArray()->one());
    } else {
        assertType('array{x: numeric-string}|null', Post::find()->select(['x' => 'ROUND(id)'])->asArray()->one());
        assertType('array{x: string}|null', Post::find()->select(['x' => 'ROUND(status)'])->asArray()->one());
    }
}

function roundingInOtherConnections(Connection $db): void
{
    assertType('array{x: numeric-string}|null', Post::find()->select(['x' => 'ROUND(id)'])->asArray()->one(Yii::$app->stringify));
    assertType('array{x: string}|null', Post::find()->select(['x' => 'ROUND(status)'])->asArray()->one(Yii::$app->stringify));
    assertType('array{x: string}|null', Post::find()->select(['x' => 'ROUND(is_pinned)'])->asArray()->one(Yii::$app->stringify));
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'ROUND(id)'])->asArray()->one(Yii::$app->sqlsrv));
    assertType('array{x: mixed}|null', Post::find()->select(['x' => 'ROUND(id)'])->asArray()->one($db));
    assertType('array{x: numeric-string|null}|null', Post::find()->select(['x' => 'ROUND(AVG(id), 2)'])->asArray()->one(Yii::$app->stringify));
    assertType('array{x: numeric-string}|null', Post::find()->select(['x' => 'COALESCE(ROUND(AVG(id), 2), 0)'])->asArray()->one(Yii::$app->stringify));
}
