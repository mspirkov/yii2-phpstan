<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $rank
 */
final class UnclearTask extends ActiveRecord
{
    /**
     * @return UnclearTaskQuery<static>
     */
    public static function find(): UnclearTaskQuery
    {
        return new UnclearTaskQuery(static::class);
    }
}
