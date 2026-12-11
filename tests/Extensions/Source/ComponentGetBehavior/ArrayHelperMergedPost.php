<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\AttributeTypecastBehavior;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\OptimisticLockBehavior;
use yii\behaviors\SluggableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\helpers\ArrayHelper;
use yii\helpers\ReplaceArrayValue;
use yii\helpers\UnsetArrayValue;

class ArrayHelperMergedPost extends Post
{
    /** @var array<string, mixed> */
    public array $dynamicConfig = [];

    public function behaviors(): array
    {
        return ArrayHelper::merge(
            parent::behaviors(),
            [
                'blameable' => ['updatedByAttribute' => false],
                'typecast' => ['class' => SluggableBehavior::class],
                'timestamp' => ['class' => BlameableBehavior::class],
                self::SLUG_BEHAVIOR => new UnsetArrayValue(),
                'object' => new ReplaceArrayValue(['class' => TimestampBehavior::class]),
                'dynamic' => $this->dynamicConfig,
                'attribute' => ['skipUpdateOnClean' => false],
                AttributeTypecastBehavior::class,
            ],
            ['optimisticLock' => OptimisticLockBehavior::class]
        );
    }
}
