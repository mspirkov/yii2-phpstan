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
abstract class BaseTaskQuery extends ActiveQuery
{
    /**
     * @return $this
     */
    public function inherited(): self
    {
        return $this->ranked();
    }

    /**
     * @return $this
     */
    public function extended(): self
    {
        return $this->andWhere(['>', 'rank', 0]);
    }

    /**
     * @return $this
     */
    public function selectingInParent(): self
    {
        return $this->select('id');
    }

    /**
     * @return $this
     */
    public function callingSubclass(): self
    {
        UnclearTaskQuery::select('id');

        return $this;
    }

    /**
     * @return $this
     */
    abstract public function abstractScope(): self;

    /**
     * @return $this
     */
    private function ranked(): self
    {
        return $this->andWhere(['>', 'rank', 0]);
    }
}
