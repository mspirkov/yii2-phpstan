<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<CustomFindPost>
 */
final class CustomFindPostQuery extends ActiveQuery
{
    public function latest(): self
    {
        return $this->orderBy(['id' => SORT_DESC]);
    }
}
