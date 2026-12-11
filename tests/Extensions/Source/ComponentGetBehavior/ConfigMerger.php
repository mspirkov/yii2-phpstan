<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

class ConfigMerger
{
    /**
     * @param array<array-key, mixed> $a
     * @param array<array-key, mixed> ...$b
     *
     * @return array<array-key, mixed>
     */
    public static function merge(array $a, array ...$b): array
    {
        return array_replace($a, ...$b);
    }
}
