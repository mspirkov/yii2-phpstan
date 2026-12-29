<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler;

use yii\base\Event;

abstract class AbstractConnectionEvents
{
    abstract public static function configureConnection(Event $event): void;
}
