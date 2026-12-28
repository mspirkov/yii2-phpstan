<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

/**
 * @property-read HiddenQueryOrder|null $hidden
 */
class ScopedOrder extends Order
{
    /**
     * @return ActiveQuery<static>
     */
    public static function findNew(): ActiveQuery
    {
        return static::find()->andWhere(['>', 'id', 0]);
    }

    /**
     * @return ActiveQuery<static>
     */
    public function findSiblings(): ActiveQuery
    {
        return static::find()->andWhere(['<>', 'id', $this->id]);
    }

    /**
     * @return ActiveQuery<HiddenQueryOrder>
     */
    public function getHidden(): ActiveQuery
    {
        return $this->hasOne(HiddenQueryOrder::class, ['id' => 'id'])->andWhere(['>', 'id', 0]);
    }

    /**
     * @return ActiveQuery<Customer>
     */
    public function findCustomers(): ActiveQuery
    {
        return Customer::find();
    }
}
