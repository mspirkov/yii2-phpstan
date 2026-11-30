<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue;

use ArrayAccess;

/**
 * @property-read int $size
 *
 * @implements ArrayAccess<string, string>
 */
abstract class Bag implements ArrayAccess
{
    public string $label = '';

    /**
     * @return mixed
     */
    public function __get(string $name)
    {
        return 0;
    }
}
