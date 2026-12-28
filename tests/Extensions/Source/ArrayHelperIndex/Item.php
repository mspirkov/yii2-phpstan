<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperIndex;

final class Item
{
    public int $id = 0;

    public ?string $name = null;

    public ?Item $parent = null;
}
