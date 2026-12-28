<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperIndex;

use yii\helpers\ArrayHelper;

final class IndexArrayHelper extends ArrayHelper
{
    public static function index($array, $key, $groups = [])
    {
        return [];
    }
}
