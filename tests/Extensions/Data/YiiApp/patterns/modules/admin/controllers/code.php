<?php

declare(strict_types=1);

namespace app\modules\admin\controllers;

use Yii;
use yii\web\Application;

use function PHPStan\Testing\assertType;

function app(): void
{
    assertType(Application::class, Yii::$app);
}
