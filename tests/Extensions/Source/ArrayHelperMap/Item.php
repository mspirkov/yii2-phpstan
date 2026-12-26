<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperMap;

/**
 * @property-read string $label
 */
final class Item
{
    public int $count = 0;

    public ?string $name = null;

    /**
     * @return mixed
     */
    public function __get(string $name)
    {
        return '';
    }
}
