<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\BlameableBehavior;

class MergeOverridingPost extends Post
{
    public function behaviors(): array
    {
        return MergeOverridingArrayHelper::merge(parent::behaviors(), ['timestamp' => BlameableBehavior::class]);
    }
}
