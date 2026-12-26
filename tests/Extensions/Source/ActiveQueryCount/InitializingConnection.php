<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount;

use yii\db\Connection;

final class InitializingConnection extends Connection
{
    protected function initConnection(): void
    {
        parent::initConnection();
    }
}
