<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount;

use yii\db\Connection;

final class ConnectionFactory
{
    public const ATTRIBUTES = [];

    public static function create(): Connection
    {
        return new Connection(self::getConfig());
    }

    /**
     * @return array<string, mixed>
     */
    public static function getConfig(): array
    {
        return ['dsn' => 'mysql:host=localhost'];
    }
}
