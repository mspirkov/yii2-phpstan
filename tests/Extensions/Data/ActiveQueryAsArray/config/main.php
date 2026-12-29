<?php

declare(strict_types=1);

use yii\base\Event;
use yii\db\Connection;

return [
    'components' => [
        'db' => ['class' => Connection::class, 'dsn' => 'pgsql:host=localhost'],
        'mysql' => ['class' => Connection::class, 'dsn' => 'mysql:host=localhost', 'emulatePrepare' => false],
        'sqlsrv' => ['class' => Connection::class, 'dsn' => 'sqlsrv:Server=localhost'],
        'stringify' => [
            'class' => Connection::class,
            'dsn' => 'pgsql:host=localhost',
            'attributes' => [PDO::ATTR_STRINGIFY_FETCHES => true],
        ],
        'afterOpen' => [
            'class' => Connection::class,
            'dsn' => 'pgsql:host=localhost',
            'on afterOpen' => static function (Event $event): void {
                $event->sender->createCommand("SET TIME ZONE 'UTC'")->execute();
            },
        ],
        'afterOpenAttribute' => [
            'class' => Connection::class,
            'dsn' => 'pgsql:host=localhost',
            'on afterOpen' => static function (Event $event): void {
                $event->sender->pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
            },
        ],
    ],
];
