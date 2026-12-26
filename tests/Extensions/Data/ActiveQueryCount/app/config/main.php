<?php

declare(strict_types=1);

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ConfiguringConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ContainerConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\EmulatingConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\InitializingConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ReconnectingConnection;
use yii\db\Connection;

$mysql = ['class' => Connection::class, 'dsn' => 'mysql:host=localhost'];
$native = $mysql + ['emulatePrepare' => false];
$stringify = $mysql + ['attributes' => [PDO::ATTR_STRINGIFY_FETCHES => true]];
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
        'mysqlAttribute' => $mysql + ['attributes' => [PDO::ATTR_EMULATE_PREPARES => false]],
        'mysqlOverriddenAttribute' => $mysql + [
            'emulatePrepare' => true,
            'attributes' => [PDO::ATTR_EMULATE_PREPARES => false],
        ],
        'stringify' => $stringify,
        'pgsql' => ['__class' => Connection::class, 'dsn' => 'pgsql:host=localhost', 'driverName' => 'PgSQL'],
        'sqlite' => ['class' => Connection::class, 'dsn' => 'sqlite::memory:'],
        'reconnecting' => ['class' => ReconnectingConnection::class] + $native,
        'slaves' => $native + ['slaveConfig' => ['emulatePrepare' => false], 'slaves' => [['dsn' => 'mysql:host=slave']]],
        'mixedSlaves' => $stringify + ['slaves' => [$slave]],
        'disabledSlaves' => $stringify + ['enableSlaves' => false, 'slaves' => [$slave]],
        'masters' => ['class' => Connection::class, 'masters' => [$slave, $slave]],
        'mixedMasters' => ['class' => Connection::class, 'masters' => [$slave, ['dsn' => 'sqlite::memory:']]],
        'invalidSlave' => $native + ['slaves' => ['mysql:host=slave']],

        'sqlsrv' => ['class' => Connection::class, 'dsn' => 'sqlsrv:Server=localhost'],
        'withoutDsn' => ['class' => Connection::class, 'dsn' => false],
        'otherDriver' => $native + ['driverName' => 'pgsql'],
        'afterOpen' => $native + ['on afterOpen' => static function (): void {}],
        'initializing' => ['class' => InitializingConnection::class] + $native,
        'configuring' => ['class' => ConfiguringConnection::class] + $native,
        'emulating' => ['class' => EmulatingConnection::class, 'dsn' => 'mysql:host=localhost'],
        'container' => ['class' => ContainerConnection::class] + $native,
        'undefinedClass' => ['class' => 'app\\db\\Undefined'] + $native,
        'closure' => static fn(): Connection => new Connection($native),
    ],
];
