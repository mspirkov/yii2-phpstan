<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\BlameableBehavior;

class StaticCallPost extends Post
{
    public function behaviors(): array
    {
        return self::defaultBehaviors();
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function defaultBehaviors(): array
    {
        return ['timestamp' => BlameableBehavior::class];
    }
}
