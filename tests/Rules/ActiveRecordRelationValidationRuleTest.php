<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\ActiveRecordRelationValidationRule;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ActiveRecordRelationValidation\Customer;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ActiveRecordRelationValidation\TraitCustomer;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordRelationValidation\Country;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordRelationValidation\MongoCountry;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordRelationValidation\Order;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordRelationValidation\RedisOrder;

/**
 * @extends AbstractTestCase<ActiveRecordRelationValidationRule>
 */
final class ActiveRecordRelationValidationRuleTest extends AbstractTestCase
{
    public function testRule(): void
    {
        $this->analyse(
            [
                self::getDataFilePath('code'),
                __DIR__ . '/Source/ActiveRecordRelationValidation/RelationsTrait.php',
            ],
            [
                [sprintf('Unknown property "missing_id" for related ActiveRecord %s in hasOne() relation link.', Country::class), 55],
                [sprintf('Unknown property "missing_country_id" for current ActiveRecord %s in hasOne() relation link.', Customer::class), 56],
                [sprintf('Unknown property "missing_customer_id" for related ActiveRecord %s in hasMany() relation link.', Order::class), 57],
                [sprintf('Unknown property "missing_id" for current ActiveRecord %s in hasMany() relation link.', Customer::class), 57],
                [sprintf('Unknown property "missing_code" for related ActiveRecord %s in hasOne() relation link.', MongoCountry::class), 97],
                [sprintf('Unknown property "missing_customer_id" for related ActiveRecord %s in hasMany() relation link.', RedisOrder::class), 129],
                [sprintf('Unknown property "missing_country_id" for current ActiveRecord %s in hasOne() relation link.', TraitCustomer::class), 23],
            ],
        );
    }

    protected static function getRuleClass(): string
    {
        return ActiveRecordRelationValidationRule::class;
    }
}
