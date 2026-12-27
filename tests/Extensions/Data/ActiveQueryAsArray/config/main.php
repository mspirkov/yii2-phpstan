<?php

declare(strict_types=1);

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
    ],
];
