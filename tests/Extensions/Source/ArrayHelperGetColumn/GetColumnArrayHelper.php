<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetColumn;

use yii\helpers\ArrayHelper;

final class GetColumnArrayHelper extends ArrayHelper
{
    public static function getColumn($array, $name, $keepKeys = true)
    {
        return [];
    }
}
