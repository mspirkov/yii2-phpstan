<?php

declare(strict_types=1);

namespace app\user\identity;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\Identity;
use yii\web\Application;
use yii\web\User;

use function PHPStan\Testing\assertType;

function resolved(Application $app): void
{
    assertType(User::class . '<' . Identity::class . '>', $app->getUser());
}
