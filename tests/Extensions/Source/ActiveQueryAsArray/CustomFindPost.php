<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

final class CustomFindPost extends BasePost
{
    public static function find(): CustomFindPostQuery
    {
        return new CustomFindPostQuery(self::class);
    }
}
