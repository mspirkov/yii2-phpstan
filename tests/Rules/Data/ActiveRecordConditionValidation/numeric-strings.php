<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ActiveRecordConditionValidation;

use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordConditionValidation\MongoCustomer;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordConditionValidation\Product;

final class ValidProductSearch
{
    /**
     * @param numeric-string $id
     * @param numeric-string|null $categoryId
     * @param numeric-string $price
     * @param numeric-string[] $ids
     */
    public function run(string $id, ?string $categoryId, string $price, array $ids): void
    {
        Product::findOne(['id' => $id]);
        Product::findOne(['id' => '15']);
        Product::findAll(['category_id' => $id]);
        Product::findAll(['category_id' => $categoryId]);
        Product::findAll(['id' => $categoryId]);
        Product::findAll(['price' => $price]);
        Product::findAll(['id' => $ids]);
        Product::updateAll(['is_active' => false], ['id' => $id]);
    }
}

final class InvalidProductSearch
{
    /**
     * @param numeric-string $id
     * @param string[] $slugs
     * @param numeric-string[] $ids
     */
    public function run(string $id, string $slug, ?string $categorySlug, array $slugs, array $ids): void
    {
        Product::findOne(['id' => $slug]);
        Product::findAll(['category_id' => $slug]);
        Product::findAll(['id' => $categorySlug]);
        Product::findAll(['price' => $slug]);
        Product::findAll(['id' => $slugs]);
        Product::findAll(['is_active' => $id]);
        Product::updateAll(['is_active' => false], ['id' => $slug]);

        // MongoDB compares the types too: `{status: '1'}` doesn't find a document with the integer 1
        MongoCustomer::findOne(['status' => $id]);
        MongoCustomer::findAll(['status' => $ids]);
    }
}
