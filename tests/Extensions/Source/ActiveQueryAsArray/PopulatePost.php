<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

final class PopulatePost extends BasePost
{
    public static function find(): PopulatePostQuery
    {
        return new PopulatePostQuery(self::class);
    }
}
