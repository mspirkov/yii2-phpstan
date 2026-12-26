<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount;

use yii\web\Application;

final class Holder
{
    public static ?Application $app = null;
}
