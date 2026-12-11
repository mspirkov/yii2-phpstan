<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ComponentGetBehavior;

use yii\behaviors\SluggableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

final class Comment extends ActiveRecord
{
    public function behaviors(): array
    {
        return ArrayHelper::merge(parent::behaviors(), [
            'timestamp' => TimestampBehavior::class,
            'sluggable' => [
                'class' => SluggableBehavior::class,
                'attribute' => 'title',
                'ensureUnique' => true,
            ],
        ]);
    }

    public function publish(): void
    {
        assertType(TimestampBehavior::class, $this->getBehavior('timestamp'));
        assertType(SluggableBehavior::class, $this->getBehavior('sluggable'));
    }
}
