<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

final class ScopedQuery extends ActiveQuery
{
    public function onlyNew(): self
    {
        return $this->andWhere(['>', 'id', 0]);
    }
}
