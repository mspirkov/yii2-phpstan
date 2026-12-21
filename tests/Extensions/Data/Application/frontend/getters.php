<?php

declare(strict_types=1);

namespace app\frontend\controllers;

use Closure;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\Mailer;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\PaymentGatewayInterface;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\PaymentsRegistry;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\PaypalGateway;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\ShopApplication;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\ShopConsoleApplication;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\StripeGateway;
use Yii;
use yii\base\Security;
use yii\console\Request as ConsoleRequest;
use yii\mail\MailerInterface;
use yii\web\Application;
use yii\web\Request;

use function PHPStan\Testing\assertType;

/**
 * @param PaymentsRegistry|ShopApplication $shopOrRegistry
 */
function resolved(Application $app, ShopApplication $shop, $shopOrRegistry): void
{
    assertType(Mailer::class, $app->getMailer());
    assertType(Mailer::class, Yii::$app->getMailer());
    assertType(PaypalGateway::class, $shop->getPayments());
    assertType(PaypalGateway::class, $shop->getUntypedPayments());
    assertType(PaypalGateway::class, $shop->getConstantPayments());
    assertType(PaypalGateway::class, $shop->getStrictPayments());
    assertType(PaypalGateway::class . '|null', $shop->findPayments());
    assertType(PaypalGateway::class . '|null', $shop->findConfiguredPayments());
    assertType(PaypalGateway::class . '|' . StripeGateway::class, $shopOrRegistry->getPayments());
}

/**
 * @param ShopApplication|ShopConsoleApplication $shopApps
 */
function skipped(Application $app, ShopApplication $shop, $shopApps): void
{
    assertType(Security::class, $app->getSecurity());
    assertType(ConsoleRequest::class . '|' . Request::class, Yii::$app->getRequest());
    assertType(MailerInterface::class, $shop->getMailer());
    assertType(PaymentGatewayInterface::class, $shop->getMagicPayments());
    assertType(PaymentGatewayInterface::class, $shop->getTraitPayments());
    assertType(PaymentGatewayInterface::class, $shop->getCheckedPayments());
    assertType(PaymentGatewayInterface::class, $shop->getPaymentsProperty());
    assertType(PaymentGatewayInterface::class, $shop->getModulePayments());
    assertType(PaymentGatewayInterface::class, $shop->getDelegatedPayments());
    assertType(Closure::class, $shop->getPaymentsGetter());
    assertType('object', $shop->getDefaultComponent());
    assertType(PaymentGatewayInterface::class, $shop->getDynamicPayments());
    assertType('object', $shop->getRemoved());
    assertType(PaymentGatewayInterface::class, $shopApps->getPayments());
}
