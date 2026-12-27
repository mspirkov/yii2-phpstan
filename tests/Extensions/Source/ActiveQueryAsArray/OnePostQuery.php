<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Post>
 */
final class OnePostQuery extends ActiveQuery
{
    /**
     * @return array{custom: int}|null
     */
    public function one($db = null): ?array
    {
        return parent::one($db);
    }
}
