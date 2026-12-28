<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use Yii;
use yii\db\ActiveQuery;

class OrderReader
{
    /**
     * @return ActiveQuery<Order>
     */
    public function returned(): ActiveQuery
    {
        return Order::find()->andWhere(['>', 'id', 0]);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public static function createStatic(): ActiveQuery
    {
        return Order::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function fromVariable(?string $title = null): ActiveQuery
    {
        $query = Order::find();
        if ($title !== null) {
            $query->andWhere(['title' => $title]);
        }

        $query = $query->orderBy('id');

        return $query->limit(10);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function fromBranches(bool $isNew): ActiveQuery
    {
        if ($isNew) {
            $query = Order::find();
        } else {
            $query = Order::find()->andWhere(['>', 'id', 0]);
        }

        $titles = array_map(static function (string $query): string {
            return trim($query);
        }, ['a']);

        return $query->andWhere(['title' => $titles]);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function fromReturns(bool $isNew): ActiveQuery
    {
        if ($isNew) {
            return Order::find();
        }

        return new ActiveQuery(Order::class);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function indexed(): ActiveQuery
    {
        return Order::find()->indexBy('id');
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function fromIndexedReturns(bool $isIndexed): ActiveQuery
    {
        if ($isIndexed) {
            return $this->indexed()->limit(10);
        }

        return Order::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function fromThis(): ActiveQuery
    {
        return $this->returned()->andWhere(['title' => 'a']);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function fromSelf(): ActiveQuery
    {
        return self::createStatic();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function fromStatic(): ActiveQuery
    {
        return static::createStatic();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function fromOtherClass(): ActiveQuery
    {
        return OrderReader::createStatic();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function overridden(): ActiveQuery
    {
        return Order::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function created(): ActiveQuery
    {
        return Yii::createObject(ActiveQuery::class, [Order::class]);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function hiddenQueryClass(): ActiveQuery
    {
        return new ScopedQuery(Order::class);
    }
}
