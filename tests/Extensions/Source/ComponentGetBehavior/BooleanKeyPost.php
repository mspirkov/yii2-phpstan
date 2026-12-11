<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\AttributeBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

class BooleanKeyPost extends ActiveRecord
{
    public function behaviors(): array
    {
        return [
            true => AttributeBehavior::class,
            'timestamp' => TimestampBehavior::class,
        ];
    }
}
