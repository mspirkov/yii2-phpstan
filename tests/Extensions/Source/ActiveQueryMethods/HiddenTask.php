<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @property int $id
 */
final class HiddenTask extends ActiveRecord
{
    /**
     * @return ActiveQuery<static>
     */
    public static function find(): ActiveQuery
    {
        return new TaskQuery(static::class);
    }
}
