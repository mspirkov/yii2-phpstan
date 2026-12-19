<?php

declare(strict_types=1);

namespace app\params\web\controllers;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\Logger;
use Yii;
use yii\web\Application;

use function PHPStan\Testing\assertType;

function params(Application $app): void
{
    // `pageSize` takes the type of its dynamic element, `timeout`, set as optional, keeps the config one as well
    assertType('array{adminEmail: string, pageSize: int<1, 100>, timeout: float|int, logger: ' . Logger::class . ', features?: array<string, bool>}', $app->params);
    assertType(Logger::class, Yii::$app->params['logger']);
}
