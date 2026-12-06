<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue;

use yii\base\Model;

/**
 * @property-read int $count
 * @property-read Item|null $item
 * @property-write string $password
 * @property-read string $status
 */
final class Record extends Model
{
    protected int $status = 1;

    public function getCount(): int
    {
        return 0;
    }

    public function getItem(): ?Item
    {
        return null;
    }

    public function setPassword(string $password): void
    {
    }

    public function getStatus(): string
    {
        return '';
    }
}
