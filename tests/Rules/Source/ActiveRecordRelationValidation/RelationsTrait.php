<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordRelationValidation;

use yii\db\ActiveQuery;

trait RelationsTrait
{
    public function getOrders(): ActiveQuery
    {
        return $this->hasMany(Order::class, ['id' => 'order_id'])->viaTable('customer_order', ['customer_id' => 'id']);
    }

    public function getCountry(): ActiveQuery
    {
        return $this->hasOne(Country::class, ['id' => 'country_id'])->via('orders');
    }

    public function getMissingCountry(): ActiveQuery
    {
        return $this->hasOne(Country::class, ['id' => 'missing_country_id']);
    }
}
