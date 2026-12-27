<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes;

use yii\mongodb\ActiveRecord;

final class Document extends ActiveRecord
{
    public function attributes(): array
    {
        return ['_id', 'name'];
    }
}
