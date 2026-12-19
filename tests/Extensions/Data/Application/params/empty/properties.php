<?php

declare(strict_types=1);

namespace app\params\empty\controllers;

use yii\web\Application;

use function PHPStan\Testing\assertType;

function params(Application $app): void
{
    assertType('array', $app->params);
}
