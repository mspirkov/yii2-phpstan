<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

class PrivateOrderReader
{
    /** @var class-string<SelectingOrder> */
    private string $modelClass = SelectingOrder::class;

    /**
     * @return ActiveQuery<Order>
     */
    public function fromPrivateMethod(): ActiveQuery
    {
        return $this->create();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function fromPrivateProperty(): ActiveQuery
    {
        return $this->modelClass::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    private function create(): ActiveQuery
    {
        return Order::find()->select('id');
    }
}
