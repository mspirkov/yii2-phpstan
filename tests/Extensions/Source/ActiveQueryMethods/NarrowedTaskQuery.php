<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @template T of ActiveRecord|array = ActiveRecord|array<string, mixed>
 *
 * @extends ActiveQuery<T>
 */
final class NarrowedTaskQuery extends ActiveQuery
{
    /**
     * @return ActiveQuery<NarrowedTask>
     */
    public function hiding(): ActiveQuery
    {
        return $this->limit(10);
    }

    public function andWhere($condition, $params = []): self
    {
        return parent::andWhere($condition, $params)->select('id');
    }
}
