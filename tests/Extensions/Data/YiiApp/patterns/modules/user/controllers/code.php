<?php

declare(strict_types=1);

namespace app\modules\user\controllers;

use Yii;
use yii\web\Application;

use function PHPStan\Testing\assertType;

function app(): void
{
    assertType(Application::class, Yii::$app);
}
