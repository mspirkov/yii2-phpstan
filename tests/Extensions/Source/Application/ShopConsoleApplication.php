<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application;

use yii\console\Application;

class ShopConsoleApplication extends Application
{
    public function getPayments(): PaymentGatewayInterface
    {
        return new StripeGateway();
    }
}
