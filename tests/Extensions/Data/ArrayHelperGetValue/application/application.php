<?php

declare(strict_types=1);

namespace app\models;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\Connection;
use yii\helpers\ArrayHelper;
use yii\web\Application;

use function PHPStan\Testing\assertType;

function params(Application $app): void
{
    assertType('string', ArrayHelper::getValue($app->params, 'adminEmail'));
    assertType('int', ArrayHelper::getValue($app->params, 'mail.port'));
    assertType('int', ArrayHelper::getValue($app->params, ['mail', 'port']));
    assertType("'def'", ArrayHelper::getValue($app->params, 'mail.user', 'def'));
    assertType('int', ArrayHelper::getValue($app, 'params.mail.port'));
}

function components(Application $app): void
{
    assertType(Connection::class, ArrayHelper::getValue($app, 'db'));
    assertType('int', ArrayHelper::getValue($app, 'db.port'));
    assertType('int', ArrayHelper::getValue($app, ['db', 'port']));
}
