<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue;

use yii\web\Application;

final class PropertyApplication extends Application
{
    public string $db = 'dsn';
}
