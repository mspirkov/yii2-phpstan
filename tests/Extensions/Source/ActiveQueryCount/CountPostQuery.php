<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Post>
 */
final class CountPostQuery extends ActiveQuery
{
    public function count($q = '*', $db = null): int
    {
        return (int) parent::count($q, $db);
    }
}
