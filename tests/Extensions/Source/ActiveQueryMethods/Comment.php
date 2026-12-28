<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveRecord;

/**
 * @property int $id
 */
final class Comment extends ActiveRecord
{
    public static function find(): CommentQuery
    {
        return new CommentQuery(self::class);
    }
}
