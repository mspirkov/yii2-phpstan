<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

final class LabeledOrder extends Order
{
    /**
     * @return NarrowingQuery<self>
     */
    public static function find(): ActiveQuery
    {
        return new NarrowingQuery(self::class);
    }
}
