<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ActiveQueryAsArray;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\BasePost;

use function PHPStan\Testing\assertType;

final class FinalStaticPost extends BasePost
{
    public static function rows(): void
    {
        assertType('array{id: int}|null', static::find()->asArray()->one());
        assertType('array{id: int}|null', self::find()->asArray()->one());
    }
}
