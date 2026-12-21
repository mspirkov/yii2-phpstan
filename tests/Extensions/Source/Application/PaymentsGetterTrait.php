<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application;

trait PaymentsGetterTrait
{
    public function getTraitPayments(): PaymentGatewayInterface
    {
        return $this->get('payments');
    }
}
