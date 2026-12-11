<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\AttributeTypecastBehavior;
use yii\behaviors\SluggableBehavior;

class MergedPost extends Post
{
    public function behaviors(): array
    {
        return array_merge(parent::behaviors(), [
            'timestamp' => SluggableBehavior::class,
            'typecastAttributes' => AttributeTypecastBehavior::class,
        ]);
    }
}
