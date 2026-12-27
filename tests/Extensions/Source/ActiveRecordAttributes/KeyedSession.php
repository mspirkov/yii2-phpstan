<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes;

use yii\redis\ActiveRecord;

final class KeyedSession extends ActiveRecord
{
    public function attributes(): array
    {
        return ['id' => 'id', 'token' => 'token'];
    }
}
