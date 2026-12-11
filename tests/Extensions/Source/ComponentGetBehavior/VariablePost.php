<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

class VariablePost extends ActiveRecord
{
    public function behaviors(): array
    {
        $behaviors = ['timestamp' => TimestampBehavior::class];

        return $behaviors;
    }
}
