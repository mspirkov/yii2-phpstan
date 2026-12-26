<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperIsAssociative;

use yii\helpers\ArrayHelper;

final class IsAssociativeArrayHelper extends ArrayHelper
{
    public static function isAssociative($array, $allStrings = true)
    {
        return false;
    }
}
