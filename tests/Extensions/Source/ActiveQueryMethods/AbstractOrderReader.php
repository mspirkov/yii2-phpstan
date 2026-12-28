<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

abstract class AbstractOrderReader
{
    /**
     * @return ActiveQuery<Order>
     */
    abstract public function create(): ActiveQuery;
}
