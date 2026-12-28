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
final class DocumentQuery extends ActiveQuery
{
    /**
     * @return $this
     */
    public function published(): self
    {
        return $this->andWhere(['status' => 'published']);
    }

    /**
     * Leaves out the content, which may be large, unless the query selects it.
     */
    public function prepare($builder)
    {
        if ($this->select === null) {
            $this->select(['id', 'title']);
        }

        return parent::prepare($builder);
    }
}
