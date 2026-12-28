<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

trait TaskQueryTrait
{
    /**
     * @return $this
     */
    public function fromTrait(): self
    {
        return $this->andWhere(['>', 'id', 0]);
    }
}
