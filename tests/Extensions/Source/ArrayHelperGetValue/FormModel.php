<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ArrayHelperGetValue;

use yii\base\DynamicModel;

/**
 * @property-read string $title
 */
final class FormModel extends DynamicModel
{
    public int $count = 0;

    public ?Item $item = null;

    public function getTitle(): string
    {
        return '';
    }
}
