<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount;

use yii\db\Connection;

final class ConfiguringConnection extends Connection
{
    public function init(): void
    {
        parent::init();
    }
}
