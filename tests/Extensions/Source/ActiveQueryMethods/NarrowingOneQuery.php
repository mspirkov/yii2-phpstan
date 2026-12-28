<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

final class NarrowingOneQuery extends ActiveQuery
{
    public function one($db = null)
    {
        $this->select('id');

        return parent::one($db);
    }
}
