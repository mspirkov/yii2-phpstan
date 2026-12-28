<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\TrustedActiveQuery;

use yii\db\ActiveQuery;

class OrderReader
{
    /**
     * @return ActiveQuery<Order>
     */
    public function buildBaseQuery(): ActiveQuery
    {
        $query = Order::find();
        $query->andWhere(['>', 'id', 0]);

        return $query;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public static function createQuery(): ActiveQuery
    {
        return Order::find()->andWhere(['>', 'id', 0]);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function buildSelectingQuery(): ActiveQuery
    {
        return Order::find()->select('id');
    }

    /**
     * @return ActiveQuery<SelectingOrder>
     */
    public function buildSelectingOrderQuery(): ActiveQuery
    {
        return SelectingOrder::find();
    }

    public function buildUntypedQuery(): ActiveQuery
    {
        return Order::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function buildUnlistedQuery(): ActiveQuery
    {
        return Order::find();
    }
}
