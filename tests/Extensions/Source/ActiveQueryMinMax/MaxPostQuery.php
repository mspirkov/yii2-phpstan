<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMinMax;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Post>
 */
final class MaxPostQuery extends ActiveQuery
{
    public function max($q, $db = null): int
    {
        return (int) parent::max($q, $db);
    }
}
