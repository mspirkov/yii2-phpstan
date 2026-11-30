<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue;

/**
 * @property-read float $magic
 */
final class Holder
{
    public Item $item;

    public ?Item $nullableItem = null;

    public ?Bag $bag = null;

    public ?Record $record = null;

    private int $secret = 0;

    public function __construct(Item $item)
    {
        $this->item = $item;
    }

    /**
     * @return mixed
     */
    public function __get(string $name)
    {
        return 1.0;
    }
}
