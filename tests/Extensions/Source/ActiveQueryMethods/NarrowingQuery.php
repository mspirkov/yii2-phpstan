<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

/**
 * @template T of LabeledOrder
 *
 * @extends ActiveQuery<T>
 */
final class NarrowingQuery extends ActiveQuery
{
    public function andWhere($condition, $params = []): self
    {
        return parent::andWhere($condition, $params)->select('id');
    }
}
