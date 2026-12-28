<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

final class HiddenQueryOrder extends Order
{
    /**
     * @return ActiveQuery<static>
     */
    public static function find(): ActiveQuery
    {
        return new NarrowingQuery(static::class);
    }
}
