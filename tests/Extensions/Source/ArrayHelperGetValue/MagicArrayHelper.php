<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue;

/**
 * @method static mixed getValue(mixed $array, mixed $key, mixed $default = null)
 */
final class MagicArrayHelper
{
    /**
     * @param array<mixed> $arguments
     *
     * @return mixed
     */
    public static function __callStatic(string $name, array $arguments)
    {
        return null;
    }
}
