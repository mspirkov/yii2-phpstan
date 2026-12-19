<?php

declare(strict_types=1);

namespace app\params\shared\controllers;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\Logger;
use yii\web\Application;

use function PHPStan\Testing\assertType;

function params(Application $app): void
{
    // Each config gets the dynamic elements, so the union of their params keeps them
    assertType(Logger::class, $app->params['logger']);
    assertType('int<1, 100>', $app->params['pageSize']);
}
