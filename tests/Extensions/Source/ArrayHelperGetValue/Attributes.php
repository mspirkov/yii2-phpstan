<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue;

final class Attributes
{
    public function __get(string $name): string
    {
        return '';
    }
}
