<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\SluggableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

class ShapePost extends ActiveRecord
{
    public bool $sluggable = false;

    /**
     * @return array{
     *     timestamp: class-string<TimestampBehavior>,
     *     sluggable?: array{class: class-string<SluggableBehavior>, attribute: string},
     * }
     */
    public function behaviors(): array
    {
        $behaviors = ['timestamp' => TimestampBehavior::class];
        if ($this->sluggable) {
            $behaviors['sluggable'] = ['class' => SluggableBehavior::class, 'attribute' => 'title'];
        }

        return $behaviors;
    }
}
