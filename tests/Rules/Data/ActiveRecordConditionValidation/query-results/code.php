<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ActiveRecordConditionValidation;

use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordConditionValidation\Customer;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordConditionValidation\Product;

final class ValidRelatedProductSearch
{
    public function run(): void
    {
        $ids = Product::find()->select('id')->column();
        Product::findAll(['id' => $ids]);

        $id = Product::find()->select('id')->orderBy(['price' => SORT_DESC])->scalar();
        Product::findOne(['id' => $id]);
    }
}

final class InvalidRelatedProductSearch
{
    public function run(): void
    {
        Product::findAll(['id' => Customer::find()->select('email')->column()]);
    }
}
