<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue;

use yii\helpers\ArrayHelper;

final class CustomArrayHelper extends ArrayHelper
{
    public static function getValue($array, $key, $default = null)
    {
        return parent::getValue($array, $key, $default);
    }
}
