<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ArrayHelperGetValue\Helpers;

use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

final class FinalArrayHelper extends ArrayHelper
{
    /**
     * @param array{a: int} $shape
     */
    public static function lookUp(array $shape): void
    {
        assertType('int', self::getValue($shape, 'a'));
        assertType('int', parent::getValue($shape, 'a'));
        assertType('int', static::getValue($shape, 'a'));
    }
}
