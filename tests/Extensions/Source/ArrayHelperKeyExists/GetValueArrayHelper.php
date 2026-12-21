<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperKeyExists;

use yii\helpers\ArrayHelper;

final class GetValueArrayHelper extends ArrayHelper
{
    public static function getValue($array, $key, $default = null)
    {
        return $default;
    }
}
