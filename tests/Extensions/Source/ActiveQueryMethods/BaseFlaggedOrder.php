<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $title
 */
abstract class BaseFlaggedOrder extends ActiveRecord
{
    /**
     * @return FlaggedQuery<static>
     */
    public static function find(): FlaggedQuery
    {
        return new FlaggedQuery(static::class, ['is_active' => false]);
    }
}
