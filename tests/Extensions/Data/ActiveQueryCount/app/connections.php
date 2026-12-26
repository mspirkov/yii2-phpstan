<?php

declare(strict_types=1);

namespace app\app\connections;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\Post;
use Yii;

use function PHPStan\Testing\assertType;

function native(): void
{
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->db));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->mysqlAttribute));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->pgsql));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->reconnecting));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->slaves));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->masters));
}

function strings(): void
{
    assertType('0|numeric-string', Post::find()->count('*', Yii::$app->stringify));
    assertType('0|numeric-string', Post::find()->count('*', Yii::$app->sqlite));
    assertType('0|numeric-string', Post::find()->count('*', Yii::$app->disabledSlaves));
}

function emulatedPrepares(): void
{
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->mysql));

    if (PHP_VERSION_ID >= 80100) {
        assertType('int<0, max>', Post::find()->count('*', Yii::$app->mysql));
        assertType('int<0, max>', Post::find()->count('*', Yii::$app->mysqlOverriddenAttribute));
    } else {
        assertType('0|numeric-string', Post::find()->count('*', Yii::$app->mysql));
        assertType('0|numeric-string', Post::find()->count('*', Yii::$app->mysqlOverriddenAttribute));
    }
}

function unknown(): void
{
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->mixedSlaves));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->mixedMasters));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->invalidSlave));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->sqlsrv));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->withoutDsn));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->otherDriver));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->afterOpen));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->initializing));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->configuring));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->emulating));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->container));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->undefinedClass));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closure));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->undefined));
}
