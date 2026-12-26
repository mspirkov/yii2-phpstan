<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Post>
 */
final class PostQuery extends ActiveQuery
{
    public function titles(): self
    {
        return $this->select('title');
    }

    public function andWhere($condition, $params = []): self
    {
        return parent::andWhere($condition, $params);
    }
}
