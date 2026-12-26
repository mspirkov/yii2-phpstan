<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperMap;

use yii\base\Model;

/**
 * @property-read int $id
 * @property-read string|null $title
 * @property-read Item|null $item
 */
final class Record extends Model
{
    public ?string $note = null;

    public function getId(): int
    {
        return 0;
    }

    public function getTitle(): ?string
    {
        return null;
    }

    public function getItem(): ?Item
    {
        return null;
    }
}
