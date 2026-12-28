<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveRecord;

/**
 * @property int $id
 */
final class ScalarTask extends ActiveRecord
{
    /**
     * @return ScalarTaskQuery<static>
     */
    public static function find(): ScalarTaskQuery
    {
        return new ScalarTaskQuery(static::class);
    }
}
