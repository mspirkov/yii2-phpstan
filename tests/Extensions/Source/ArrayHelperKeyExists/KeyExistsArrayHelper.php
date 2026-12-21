<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperKeyExists;

use yii\helpers\ArrayHelper;

final class KeyExistsArrayHelper extends ArrayHelper
{
    public static function keyExists($key, $array, $caseSensitive = true)
    {
        return isset($array[$key]);
    }
}
