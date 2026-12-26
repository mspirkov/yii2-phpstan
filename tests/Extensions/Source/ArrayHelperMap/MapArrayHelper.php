<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperMap;

use yii\helpers\ArrayHelper;

final class MapArrayHelper extends ArrayHelper
{
    public static function map($array, $from, $to, $group = null)
    {
        return [];
    }
}
