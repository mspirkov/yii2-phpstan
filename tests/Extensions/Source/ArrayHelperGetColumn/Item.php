<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetColumn;

final class Item
{
    public int $count = 0;

    public ?Item $parent = null;
}
