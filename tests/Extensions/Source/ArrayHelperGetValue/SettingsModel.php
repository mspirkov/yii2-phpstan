<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue;

use yii\base\Model;

final class SettingsModel extends Model
{
    public int $count = 0;

    /**
     * @var array<string, string>
     */
    private array $values = ['count' => 'x'];

    public function offsetExists($offset): bool
    {
        return isset($this->values[$offset]);
    }

    /**
     * @return mixed
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->values[$offset];
    }
}
