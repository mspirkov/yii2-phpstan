<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

class GeneralArrayPost extends ActiveRecord
{
    /**
     * @return array<string, class-string>
     */
    public function behaviors(): array
    {
        return ['timestamp' => TimestampBehavior::class];
    }
}
