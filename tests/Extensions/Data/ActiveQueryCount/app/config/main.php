<?php

declare(strict_types=1);

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ConfiguringConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ContainerConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\EmulatingConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\InitializingConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ReconnectingConnection;
use yii\db\Connection;

$mysql = ['class' => Connection::class, 'dsn' => 'mysql:host=localhost'];
$native = array_merge($mysql, ['emulatePrepare' => false]);
$stringify = array_merge($mysql, ['attributes' => [PDO::ATTR_STRINGIFY_FETCHES => true]]);
$slave = ['dsn' => 'mysql:host=slave', 'emulatePrepare' => false];

return [
    'container' => [
        'definitions' => [
            ContainerConnection::class => ['attributes' => [PDO::ATTR_STRINGIFY_FETCHES => true]],
        ],
    ],
    'components' => [
        'db' => $native,
        'mysql' => $mysql,
        'mysqlAttribute' => array_merge($mysql, ['attributes' => [PDO::ATTR_EMULATE_PREPARES => false]]),
        'mysqlOverriddenAttribute' => array_merge($mysql, [
            'emulatePrepare' => true,
            'attributes' => [PDO::ATTR_EMULATE_PREPARES => false],
        ]),
        'stringify' => $stringify,
        'pgsql' => ['__class' => Connection::class, 'dsn' => 'pgsql:host=localhost', 'driverName' => 'PgSQL'],
        'sqlite' => ['class' => Connection::class, 'dsn' => 'sqlite::memory:'],
        'reconnecting' => array_merge($native, ['class' => ReconnectingConnection::class]),
        'slaves' => array_merge($native, [
            'slaveConfig' => ['emulatePrepare' => false],
            'slaves' => [['dsn' => 'mysql:host=slave']],
        ]),
        'mixedSlaves' => array_merge($stringify, ['slaves' => [$slave]]),
        'disabledSlaves' => array_merge($stringify, ['enableSlaves' => false, 'slaves' => [$slave]]),
        'masters' => ['class' => Connection::class, 'masters' => [$slave, $slave]],
        'mixedMasters' => ['class' => Connection::class, 'masters' => [$slave, ['dsn' => 'sqlite::memory:']]],
        'invalidSlave' => array_merge($native, ['slaves' => ['mysql:host=slave']]),

        'sqlsrv' => ['class' => Connection::class, 'dsn' => 'sqlsrv:Server=localhost'],
        'withoutDsn' => ['class' => Connection::class, 'dsn' => false],
        'otherDriver' => array_merge($native, ['driverName' => 'pgsql']),
        'afterOpen' => array_merge($native, ['on afterOpen' => static function (): void {}]),
        'initializing' => array_merge($native, ['class' => InitializingConnection::class]),
        'configuring' => array_merge($native, ['class' => ConfiguringConnection::class]),
        'emulating' => ['class' => EmulatingConnection::class, 'dsn' => 'mysql:host=localhost'],
        'container' => array_merge($native, ['class' => ContainerConnection::class]),
        'undefinedClass' => array_merge($native, ['class' => 'app\\db\\Undefined']),
        'closure' => static fn(): Connection => new Connection($native),
    ],
];
