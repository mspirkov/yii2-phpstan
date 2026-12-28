<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryColumn;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Post>
 */
final class ColumnPostQuery extends ActiveQuery
{
    /**
     * @return list<string>
     */
    public function column($db = null): array
    {
        return array_map('strval', array_values(parent::column($db)));
    }
}
