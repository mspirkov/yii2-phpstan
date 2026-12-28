<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

final class ShadowingOrderReader extends PrivateOrderReader
{
    /** @var class-string<Order> */
    private string $modelClass = Order::class;

    /**
     * @return ActiveQuery<Order>
     */
    public function own(): ActiveQuery
    {
        return $this->create();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function ownProperty(): ActiveQuery
    {
        return $this->modelClass::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    private function create(): ActiveQuery
    {
        return Order::find();
    }
}
