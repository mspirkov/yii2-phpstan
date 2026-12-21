<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application;

use Closure;
use Yii;
use yii\mail\MailerInterface;
use yii\web\Application;

class ShopApplication extends Application
{
    use PaymentsGetterTrait;

    private const PAYMENTS_ID = 'payments';

    public string $paymentsId = 'payments';

    public bool $strict = true;

    public function getPayments(): PaymentGatewayInterface
    {
        return $this->get('payments');
    }

    public function getUntypedPayments()
    {
        return $this->get('payments');
    }

    public function getConstantPayments(): PaymentGatewayInterface
    {
        return $this->get(self::PAYMENTS_ID);
    }

    public function getStrictPayments(): PaymentGatewayInterface
    {
        return $this->get('payments', true);
    }

    public function findPayments(): ?PaymentGatewayInterface
    {
        return $this->get('payments', false);
    }

    public function findConfiguredPayments(): ?PaymentGatewayInterface
    {
        return $this->get('payments', $this->strict);
    }

    public function getMailer(): MailerInterface
    {
        return Yii::createObject(Mailer::class);
    }

    public function getCheckedPayments(): PaymentGatewayInterface
    {
        $payments = $this->get('payments');
        assert($payments instanceof PaymentGatewayInterface);

        return $payments;
    }

    public function getPaymentsProperty(): PaymentGatewayInterface
    {
        return $this->payments;
    }

    public function getYiiAppPayments(): PaymentGatewayInterface
    {
        return Yii::$app->get('payments');
    }

    public function getDelegatedPayments(): PaymentGatewayInterface
    {
        return $this->getPayments();
    }

    public function getPaymentsGetter(): Closure
    {
        return $this->get(...);
    }

    public function getDefaultComponent(): object
    {
        return $this->get();
    }

    public function getDynamicPayments(): PaymentGatewayInterface
    {
        return $this->get($this->paymentsId);
    }

    public function getRemoved(): object
    {
        return $this->get('removed');
    }
}
