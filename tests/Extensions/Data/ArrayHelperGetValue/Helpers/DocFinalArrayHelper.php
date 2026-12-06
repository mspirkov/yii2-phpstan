<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ArrayHelperGetValue\Helpers;

use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

/**
 * @final
 */
class DocFinalArrayHelper extends ArrayHelper
{
    /**
     * @param array{a: int} $shape
     */
    public static function lookUp(array $shape): void
    {
        assertType('mixed', self::getValue($shape, 'a'));
        assertType('mixed', static::getValue($shape, 'a'));
    }
}
