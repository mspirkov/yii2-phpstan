<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

trait OrderQueryTrait
{
    /**
     * @return ActiveQuery<Order>
     */
    public function fromTrait(): ActiveQuery
    {
        return Order::find();
    }
}
