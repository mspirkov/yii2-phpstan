<?php

declare(strict_types=1);

use MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler\ConnectionEvents;
use MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler\NullsafeConnectionEvents;
use MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler\ReplicaConnectionEvents;
use yii\base\Event;
use yii\db\Connection;

$driver = 'mysql';

return [
    'empty' => static function (): void {},
    'command' => static function (Event $event): void {
        /** @var Connection $db */
        $db = $event->sender;
        $db->createCommand("SET time_zone = '+00:00'")->execute();
    },
    'arrowFunction' => static fn(Event $event) => $event->sender->pdo->exec("SET time_zone = '+00:00'"),
    'applicationDb' => static function () use ($driver): void {
        Yii::$app->getDb()->createCommand("SET @driver = '$driver'")->execute();
    },
    'timeZone' => static function (Event $event): void {
        $time = new DateTime('now', new DateTimeZone(Yii::$app->timeZone));
        $offset = sprintf('%s', $time->format('P'));
        $event->sender->createCommand('SET time_zone = :offset', [':offset' => $offset])->execute();
        $event->handled = true;
    },
    'masterPdo' => static function (Event $event): void {
        $pdo = $event->sender->getMasterPdo();
        $pdo->sqliteCreateFunction('regexp', static fn($pattern, $value) => preg_match("/$pattern/", $value), 2);
        $pdo->exec('PRAGMA foreign_keys = ON');
    },
    'concatenatedSql' => static function (Event $event): void {
        $sql = "SET time_zone = '+00:00'";
        $sql .= ", sql_mode = ''";
        $sql = $sql . ';';
        $event->sender->createCommand($sql)->execute();
        Yii::debug($sql);
    },
    'transaction' => static function (Event $event): void {
        $transaction = $event->sender->beginTransaction();
        $event->sender->createCommand("SET LOCAL search_path TO 'app'")->execute();
        $transaction->commit();
    },
    'foreach' => static function (Event $event): void {
        foreach (["SET time_zone = '+00:00'", "SET sql_mode = ''"] as $sql) {
            $event->sender->createCommand($sql)->execute();
            Yii::debug($sql);
        }
    },
    'foreachDestructuring' => static function (Event $event): void {
        foreach ([['time_zone', '+00:00'], ['sql_mode', '']] as [$name, $value]) {
            $event->sender->createCommand("SET $name = :value", [':value' => $value])->execute();
            Yii::debug($name);
        }
    },
    'destructuring' => static function (Event $event): void {
        [$name, $value] = explode('=', 'time_zone=+00:00');
        $event->sender->masterPdo->exec("SET $name = '$value'");
        Yii::debug($name);
    },
    'coalesceAssignment' => static function (Event $event): void {
        $timeZone = Yii::$app->params['dbTimeZone'];
        $timeZone ??= 'UTC';
        $event->sender->createCommand('SET time_zone = :zone', [':zone' => $timeZone])->execute();
        Yii::debug($timeZone);
    },
    'closure' => static function (): void {
        Yii::$app->formatter->defaultTimeZone = 'UTC';
        Yii::$app->on('afterRequest', static function (): void {
            Yii::$app->db->createCommand('SELECT RELEASE_ALL_LOCKS()')->execute();
        });
    },
    'method' => [ConnectionEvents::class, 'setSqlMode'],
    'methodString' => ConnectionEvents::class . '::setSqlMode',
    'methodInAnotherCase' => [ConnectionEvents::class, 'SetSQLMode'],
    'inheritedMethod' => [ReplicaConnectionEvents::class, 'setSqlMode'],
    'nullsafeMethod' => [NullsafeConnectionEvents::class, 'setTimeZone'],
    'objectMethod' => [new ConnectionEvents(), 'setSqlMode'],
];
