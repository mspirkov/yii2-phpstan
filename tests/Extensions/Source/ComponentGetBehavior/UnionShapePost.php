<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

class UnionShapePost extends ActiveRecord
{
    public bool $blameable = false;

    /**
     * @return array{timestamp: class-string<TimestampBehavior>}|array{
     *     timestamp: class-string<BlameableBehavior>,
     *     blameable: class-string<BlameableBehavior>,
     * }
     */
    public function behaviors(): array
    {
        return $this->blameable
            ? ['timestamp' => BlameableBehavior::class, 'blameable' => BlameableBehavior::class]
            : ['timestamp' => TimestampBehavior::class];
    }
}
