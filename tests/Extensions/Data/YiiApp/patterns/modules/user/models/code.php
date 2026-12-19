<?php

declare(strict_types=1);

namespace app\modules\user\models;

use Yii;
use yii\console\Application as ConsoleApplication;
use yii\web\Application;

use function PHPStan\Testing\assertType;

function app(): void
{
    assertType(ConsoleApplication::class . '|' . Application::class, Yii::$app);
}
