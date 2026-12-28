<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveRecord;

/**
 * @property int $id
 */
final class NarrowedTask extends ActiveRecord
{
    /**
     * @return NarrowedTaskQuery<static>
     */
    public static function find(): NarrowedTaskQuery
    {
        return new NarrowedTaskQuery(static::class);
    }
}
