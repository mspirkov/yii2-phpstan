<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperIsIndexed;

use yii\helpers\ArrayHelper;

final class IsIndexedArrayHelper extends ArrayHelper
{
    public static function isIndexed($array, $consecutive = false)
    {
        return false;
    }
}
