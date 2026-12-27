<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use Yii;

final class CreatedPost extends BasePost
{
    public static function find(): CustomFindPostQuery
    {
        return Yii::createObject(CustomFindPostQuery::class, [self::class]);
    }
}
