<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQuerySumAverage;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Post>
 */
final class SumPostQuery extends ActiveQuery
{
    public function sum($q, $db = null): int
    {
        return (int) parent::sum($q, $db);
    }
}
