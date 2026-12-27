<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ActiveQueryAsArray;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\BasePost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\ScopedPost;

use function PHPStan\Testing\assertType;

class LateStaticPost extends BasePost
{
    public static function rows(): void
    {
        assertType('array{id: int, ...<string, mixed>}|null', static::find()->asArray()->one());
        assertType('array{id: int, ...<string, mixed>}|null', self::find()->asArray()->one());
        assertType('array{id: int, ...<string, mixed>}|null', parent::find()->asArray()->one());
        assertType('array{id: int}|null', static::find()->select('id')->asArray()->one());
        assertType('array{id: int, parent: mixed, ...<string, mixed>}|null', static::find()->select('id')->with('parent')->asArray()->one());
        assertType('array{id: int}|null', ScopedPost::find()->asArray()->one());
    }
}
