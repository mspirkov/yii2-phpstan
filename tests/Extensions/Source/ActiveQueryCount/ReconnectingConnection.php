<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount;

use yii\db\Connection;

final class ReconnectingConnection extends Connection
{
    public int $reconnectCount = 3;
}
