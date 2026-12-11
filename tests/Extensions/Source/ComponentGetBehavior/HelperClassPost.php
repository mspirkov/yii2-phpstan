<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\BlameableBehavior;
use yii\helpers\ArrayHelper;

class HelperClassPost extends Post
{
    /** @var class-string<ArrayHelper> */
    public string $helperClass = ArrayHelper::class;

    public function behaviors(): array
    {
        return $this->helperClass::merge(parent::behaviors(), ['timestamp' => BlameableBehavior::class]);
    }
}
