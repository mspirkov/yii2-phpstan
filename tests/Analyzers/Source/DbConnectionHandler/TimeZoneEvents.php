<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler;

use yii\base\Event;

trait TimeZoneEvents
{
    public static function setTimeZone(Event $event): void
    {
        $event->sender->createCommand("SET time_zone = '+00:00'")->execute();
    }
}
