<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes;

use yii\redis\ActiveRecord;

class Session extends ActiveRecord
{
    private const ATTRIBUTE_TOKEN = 'token';

    public function attributes(): array
    {
        return ['id', self::ATTRIBUTE_TOKEN];
    }
}
