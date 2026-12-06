<?php

declare(strict_types=1);

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue\Connection;

return [
    'components' => [
        'db' => ['class' => Connection::class],
    ],
    'params' => [
        'adminEmail' => 'admin@example.com',
        'mail' => [
            'host' => 'localhost',
            'port' => 25,
        ],
    ],
];
