<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar;

use yii\db\ActiveRecord;

/**
 * @property int $id
 */
final class CustomFindPost extends ActiveRecord
{
    public static function find(): CustomFindPostQuery
    {
        return new CustomFindPostQuery(self::class);
    }
}
