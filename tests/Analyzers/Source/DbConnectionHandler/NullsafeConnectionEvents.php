<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler;

use Throwable;
use Yii;
use yii\base\Event;

final class NullsafeConnectionEvents
{
    public static function setTimeZone(Event $event): void
    {
        try {
            $event->sender?->createCommand("SET time_zone = '+00:00'")->execute();
        } catch (Throwable) {
            Yii::error('Could not set the time zone.');
        }
    }

    public static function configureConnection(Event $event): void
    {
        ConnectionEvents::configure($event?->sender);
    }
}
