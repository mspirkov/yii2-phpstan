<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application;

class PaymentsRegistry
{
    public function get(string $id): StripeGateway
    {
        return new StripeGateway();
    }

    public function getPayments(): StripeGateway
    {
        return $this->get('payments');
    }
}
