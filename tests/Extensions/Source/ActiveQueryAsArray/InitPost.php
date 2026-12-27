<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;

final class InitPost extends BasePost
{
    public static function find(): ActiveQuery
    {
        return new InitPostQuery(self::class);
    }
}
