<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\helpers\ArrayHelper;

class MergeOverridingArrayHelper extends ArrayHelper
{
    public static function merge($a, ...$b)
    {
        return array_replace($a, ...$b);
    }
}
