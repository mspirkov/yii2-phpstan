<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\TrustedActiveQuery;

use yii\db\ActiveQuery;

interface OrderQueryFactoryInterface
{
    /**
     * @return ActiveQuery<Order>
     */
    public function create(): ActiveQuery;
}
