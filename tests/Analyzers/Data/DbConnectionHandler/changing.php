<?php

declare(strict_types=1);

use MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler\AbstractConnectionEvents;
use MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler\ConnectionEvents;
use MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler\NullsafeConnectionEvents;
use yii\base\Event;

$driver = 'mysql';

return [
    'attribute' => static function (Event $event): void {
        $event->sender->pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
    },
    'attributeOfMasterPdo' => static function (Event $event): void {
        $pdo = $event->sender->getMasterPdo();
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    },
    'attributeOfUnknownObject' => static function (): void {
        ConnectionEvents::getPdo()->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
    },
    'attributeInNestedClosure' => static function (Event $event): void {
        array_map(static fn(int $attribute) => $event->sender->pdo->setAttribute($attribute, true), [17, 20]);
    },
    'property' => static function (Event $event): void {
        $event->sender->attributes[PDO::ATTR_STRINGIFY_FETCHES] = true;
        $event->sender->close();
    },
    'propertyItem' => static function (Event $event): void {
        $event->sender->slaveConfig['attributes'][PDO::ATTR_STRINGIFY_FETCHES] = true;
    },
    'foreachConnection' => static function (Event $event): void {
        $db = null;
        foreach ([$event->sender, Yii::$app->db] as $db) {
            ConnectionEvents::configure($db);
        }
    },
    'foreachPassedLater' => static function (Event $event): void {
        $previous = null;
        $current = null;
        foreach ([1, 2] as $step) {
            ConnectionEvents::configure($previous);
            $previous = $current;
            $current = $event->sender;
        }
    },
    'reference' => static function (Event $event): void {
        $db = &$event->sender;
        ConnectionEvents::configure($db);
    },
    'reassignedParameter' => static function ($db): void {
        ConnectionEvents::configure($db);
        $db = null;
    },
    'capturedVariable' => static function () use ($driver): void {
        ConnectionEvents::configure($driver);
        $driver = null;
    },
    'combinedAttributes' => static function (Event $event): void {
        $event->sender->attributes += [PDO::ATTR_STRINGIFY_FETCHES => true];
    },
    'connectionMethod' => static function (Event $event): void {
        $event->sender->enableStringNumbers();
    },
    'dynamicMethod' => static function (Event $event) use ($driver): void {
        $event->sender->{$driver}();
    },
    'dynamicPropertyPassed' => static function () use ($driver): void {
        ConnectionEvents::configure(Yii::$app->{$driver});
    },
    'dynamicProperty' => static function (Event $event) use ($driver): void {
        $event->sender->{$driver} = true;
    },
    'passed' => static function (Event $event): void {
        $context = ['connection' => $event->sender];
        $options = $context;
        ConnectionEvents::configure($options);
    },
    'passedVariable' => static function (Event $event): void {
        ConnectionEvents::configure(${'event'});
    },
    'passedEvent' => static fn(Event $event) => ConnectionEvents::configure($event),
    'capturedByNestedClosure' => static function (Event $event): void {
        $db = $event->sender;
        Yii::$app->on('afterRequest', static function () use ($db): void {
            ConnectionEvents::configure($db);
        });
    },
    'passedToConstructor' => static fn(Event $event) => new ArrayObject([$event->sender]),
    'passedToFunction' => static fn(Event $event) => call_user_func([ConnectionEvents::class, 'configure'], $event),
    'passedDb' => static fn() => ConnectionEvents::configure(Yii::$app->getDb()),
    'stored' => static function (Event $event): void {
        ConnectionEvents::$connection = $event->sender;
    },
    'callable' => static function (Event $event): void {
        $setAttribute = [$event->sender->pdo, 'setAttribute'];
        $setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
    },
    'eval' => static function (Event $event): void {
        eval('$event->sender->pdo->setAttribute(17, true);');
    },
    'include' => static function (Event $event): void {
        require __DIR__ . '/connection-setup.php';
    },
    'changingMethod' => [ConnectionEvents::class, 'setAttributes'],
    'nullsafeMethod' => [NullsafeConnectionEvents::class, 'configureConnection'],
    'abstractMethod' => [AbstractConnectionEvents::class, 'configureConnection'],
    'traitMethod' => [ConnectionEvents::class, 'setTimeZone'],
    'undefinedMethod' => [ConnectionEvents::class, 'undefined'],
    'undefinedClass' => ['app\\db\\UndefinedEvents', 'setSqlMode'],
    'function' => 'app\\db\\setSqlMode',
    'invokableObject' => new ArrayObject(),
    'objectWithoutMethod' => [new ConnectionEvents()],
    'invalid' => true,
    'internal' => Closure::fromCallable('uniqid'),
];
