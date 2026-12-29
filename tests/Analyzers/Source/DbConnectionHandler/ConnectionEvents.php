<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler;

use Closure;
use Throwable;
use Yii;
use yii\base\Event;
use yii\db\Connection;

class ConnectionEvents
{
    use TimeZoneEvents;

    public static ?Connection $connection = null;

    public static function setSqlMode(Event $event): void
    {
        if ($event->sender->driverName !== 'mysql') {
            return;
        }

        try {
            $event->sender->createCommand("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'")->execute();
        } catch (Throwable $e) {
            Yii::error('Could not switch the SQL mode: ' . $e->getMessage());
            Yii::error($e);
        }
    }

    public static function setAttributes(Event $event): void
    {
        foreach (Yii::$app->params['pdoAttributes'] as $attribute => $value) {
            $event->sender->getMasterPdo()->setAttribute($attribute, $value);
        }
    }

    public static function createTimeZoneHandler(string $timeZone): Closure
    {
        return static function (Event $event) use ($timeZone): void {
            $event->sender->createCommand('SET time_zone = :zone', [':zone' => $timeZone])->execute();
        };
    }

    /**
     * @param mixed $context
     */
    public static function configure($context): void {}
}
