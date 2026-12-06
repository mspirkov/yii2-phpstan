<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue;

final class Passthrough
{
    /**
     * @template T
     *
     * @param T $value
     *
     * @return T
     */
    public static function value($value)
    {
        return $value;
    }
}
