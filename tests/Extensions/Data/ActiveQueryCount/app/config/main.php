<?php

declare(strict_types=1);

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ConfiguringConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ConnectionFactory;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ContainerConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\EmulatingConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\InitializingConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\MasterConnection;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ReconnectingConnection;
use yii\base\Event;
use yii\db\Connection;
use yii\di\Container;
use yii\di\Instance;
use yii\helpers\ArrayHelper;

$mysql = ['class' => Connection::class, 'dsn' => 'mysql:host=localhost'];
$native = array_merge($mysql, ['emulatePrepare' => false]);
$stringify = array_merge($mysql, ['attributes' => [PDO::ATTR_STRINGIFY_FETCHES => true]]);
$slave = ['dsn' => 'mysql:host=slave', 'emulatePrepare' => false];
$config = ['dsn' => 'mysql:host=localhost', 'emulatePrepare' => false];
$stringifyConfig = ['dsn' => 'mysql:host=localhost', 'attributes' => [PDO::ATTR_STRINGIFY_FETCHES => true]];
$servers = ['main' => $config];
$driver = 'mysql';
$timeZone = static function (Event $event): void {
    $event->sender->createCommand("SET time_zone = '+00:00'")->execute();
};
$stringifyFetches = static function (Event $event): void {
    $event->sender->pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
};

return [
    'container' => [
        'definitions' => [
            ContainerConnection::class => ['attributes' => [PDO::ATTR_STRINGIFY_FETCHES => true]],
            MasterConnection::class => ['masters' => [$slave]],

            'definition' => $native,
            'definition.alias' => 'definition',
            'definition.instance' => Instance::of('definition'),
            'definition.emptyParams' => [$native, []],
            'definition.params' => [$native, [['dsn' => 'sqlite::memory:']]],
            'definition.cycle' => 'definition.otherCycle',
            'definition.otherCycle' => 'definition.cycle',
            'definition.object' => new Connection($config),
            'definition.callable' => [ConnectionFactory::class, 'create'],
            'definition.afterOpen' => array_merge($native, ['on afterOpen' => $timeZone]),
            'definition.afterOpenAttribute' => array_merge($native, ['on afterOpen' => $stringifyFetches]),
            'definition.withoutClass' => ['dsn' => 'mysql:host=localhost'],

            'closure.passedConfig' => static fn(Container $container, array $params, array $config): Connection
                => new Connection($config),
            'closure.ignoredConfig' => static fn(): Connection => new Connection($stringifyConfig),
            'closure.variadicConfig' => static fn(Container $container, array $params, ...$config): Connection
                => new Connection($config),
        ],
        'singletons' => [
            'closure.singleton' => static function () use ($servers): Connection {
                /** @var array<string, mixed> $config */
                $config = array_merge_recursive($servers['main'], [
                    'charset' => 'utf8mb4',
                ]);

                return new Connection($config);
            },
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
        'constructorConfig' => array_merge($native, ['__construct()' => [$stringifyConfig]]),
        'sharedPdo' => array_merge($native, ['pdo' => new stdClass()]),
        'customPdoClass' => array_merge($native, ['pdoClass' => 'app\\db\\StringifyingPdo']),
        'initializing' => array_merge($native, ['class' => InitializingConnection::class]),
        'configuring' => array_merge($native, ['class' => ConfiguringConnection::class]),
        'emulating' => ['class' => EmulatingConnection::class, 'dsn' => 'mysql:host=localhost'],
        'container' => array_merge($native, ['class' => ContainerConnection::class]),
        'undefinedClass' => array_merge($native, ['class' => 'app\\db\\Undefined']),
        'closure' => static fn(): Connection => new Connection($config),

        'definition' => 'definition',
        'definitionAlias' => ['class' => 'definition.alias'],
        'definitionInstance' => 'definition.instance',
        'definitionEmptyParams' => 'definition.emptyParams',
        'definitionOverridden' => ['class' => 'definition', 'attributes' => [PDO::ATTR_STRINGIFY_FETCHES => true]],
        'definitionParams' => 'definition.params',
        'definitionCycle' => 'definition.cycle',
        'definitionObject' => 'definition.object',
        'definitionCallable' => 'definition.callable',
        'definitionWithoutClass' => 'definition.withoutClass',
        'definitionSlave' => array_merge($native, ['slaves' => [array_merge($slave, ['class' => ContainerConnection::class])]]),
        'definitionMasters' => ['class' => MasterConnection::class],
        'masterDefinition' => ['class' => Connection::class, 'masters' => [array_merge($native, ['class' => 'definition'])]],

        'closureSingleton' => ['class' => 'closure.singleton'],
        'closurePassedConfig' => array_merge($native, ['class' => 'closure.passedConfig']),
        'closureIgnoredConfig' => array_merge($native, ['class' => 'closure.ignoredConfig']),
        'closureVariadicConfig' => array_merge($native, ['class' => 'closure.variadicConfig']),
        'closureUnknownPassword' => static fn(): Connection => new Connection([
            'dsn' => "$driver:host=" . getenv('MSPIRKOV_YII2_UNDEFINED_HOST'),
            'password' => random_bytes(8),
            'attributes' => [PDO::ATTR_STRINGIFY_FETCHES => PHP_VERSION_ID > 0],
        ]),
        'closureMerged' => static fn(): Connection => new Connection(array_merge($config, ['password' => uniqid()])),
        'closureSpread' => static fn(): Connection => new Connection([...[1], 2, ...$config]),
        'closureArrayHelper' => static fn(): Connection => new Connection(ArrayHelper::merge($config, [
            'attributes' => [PDO::ATTR_STRINGIFY_FETCHES => true],
        ])),
        'closureClassName' => static fn(): Connection => new Connection([
            'dsn' => Connection::class === 'yii\\db\\Connection' ? 'pgsql:host=localhost' : 'mysql:host=localhost',
        ]),

        'closureWithoutConfig' => static fn(): Connection => new Connection(),
        'closureUnknownConfig' => static fn(): Connection => new Connection(ConnectionFactory::getConfig()),
        'closureUnpackedConfig' => static fn(): Connection => new Connection(...[$config]),
        'closureExtraArgument' => static fn(): Connection => new Connection($config, []),
        'closureUnknownClass' => static fn(): Connection => new $servers['class']($config),
        'closureUnknownVariable' => static fn(): Connection => new Connection($undefined),
        'closureUnknownDsn' => static fn(): Connection => new Connection(['dsn' => 'mysql:' . uniqid()] + $config),
        'closureUnknownPart' => static fn(): Connection => new Connection(['dsn' => "mysql:{$servers['main']}"]),
        'closureUnknownKey' => static fn(): Connection => new Connection([uniqid() => 1]),
        'closureUnknownSpread' => static fn(): Connection => new Connection([...ConnectionFactory::getConfig()]),
        'closureUnknownMerge' => static fn(): Connection => new Connection(
            array_merge($config, ConnectionFactory::getConfig())
        ),
        'closureUnknownArgument' => static fn(): Connection => new Connection(array_replace(...[$config])),
        'closureInvalidMerge' => static fn(): Connection => new Connection(ArrayHelper::merge($config, 'invalid')),
        'closureUndefinedHelper' => static fn(): Connection => new Connection(\app\UndefinedHelper::merge($config, [])),
        'closureUnknownAttribute' => static fn(): Connection => new Connection([
            'dsn' => 'pgsql:host=localhost',
            'attributes' => [PDO::ATTR_STRINGIFY_FETCHES => (bool) random_int(0, 1)],
        ]),
        'closureUnknownAttributes' => static fn(): Connection => new Connection([
            'dsn' => 'pgsql:host=localhost',
            'attributes' => ConnectionFactory::ATTRIBUTES,
        ]),
        'closureUnknownVariablePart' => static function (): Connection {
            $config = ['dsn' => 'pgsql:host=localhost', 'password' => uniqid()];
            $dsn = $config['dsn'];

            return new Connection(['dsn' => $dsn, 'attributes' => $config['attributes'] ?? []]);
        },
        'closureBranching' => static function () use ($config): Connection {
            if (PHP_SAPI === 'cli') {
                return new Connection($config);
            }

            return new Connection();
        },
        'closureItemAssignment' => static function () use ($config): Connection {
            $config['dsn'] = 'sqlite::memory:';

            return new Connection($config);
        },
        'closureFactory' => static function (): Connection {
            return ConnectionFactory::create();
        },
        'closureWithoutReturn' => static function (): void {},
        'closureInternal' => Closure::fromCallable('uniqid'),
        'closureAfterOpen' => static fn(): Connection => new Connection(array_merge($config, [
            'on afterOpen' => static function (Event $event): void {
                $event->sender->createCommand("SET time_zone = '+00:00'")->execute();
            },
        ])),
        'closureAfterOpenAttribute' => static fn(): Connection => new Connection(array_merge($config, [
            'on afterOpen' => static fn(Event $event) => $event->sender->pdo->setAttribute(17, true),
        ])),

        'afterOpenCommand' => array_merge($native, ['on afterOpen' => $timeZone]),
        'afterOpenAttribute' => array_merge($native, ['on afterOpen' => $stringifyFetches]),
        'afterOpenStrings' => array_merge($stringify, ['on afterOpen' => $timeZone]),
        'afterOpenSlave' => array_merge($native, ['slaves' => [array_merge($slave, ['on afterOpen' => $timeZone])]]),
        'afterOpenSlaveAttribute' => array_merge($native, [
            'slaveConfig' => ['on afterOpen' => $stringifyFetches],
            'slaves' => [$slave],
        ]),
        'afterOpenMaster' => [
            'class' => Connection::class,
            'masterConfig' => ['on afterOpen' => $timeZone],
            'masters' => [$slave],
        ],
        'afterOpenMasterAttribute' => [
            'class' => Connection::class,
            'masters' => [$slave, array_merge($slave, ['on afterOpen' => $stringifyFetches])],
        ],
        'afterOpenDefinition' => ['class' => 'definition.afterOpen'],
        'afterOpenDefinitionAttribute' => ['class' => 'definition.afterOpenAttribute'],
    ],
];
