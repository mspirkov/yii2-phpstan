<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes;

use yii\redis\ActiveRecord;

final class EmptySession extends ActiveRecord
{
    public function attributes(): array
    {
        return [];
    }
}
