<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\SluggableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

class UnsealedConfigPost extends ActiveRecord
{
    /**
     * @return array{
     *     timestamp: array{class: class-string<TimestampBehavior>, ...},
     *     sluggable: array{class: class-string<SluggableBehavior>, __class?: class-string, ...},
     * }
     */
    public function behaviors(): array
    {
        return [
            'timestamp' => ['class' => TimestampBehavior::class, 'value' => 1],
            'sluggable' => ['class' => SluggableBehavior::class, 'attribute' => 'title'],
        ];
    }
}
