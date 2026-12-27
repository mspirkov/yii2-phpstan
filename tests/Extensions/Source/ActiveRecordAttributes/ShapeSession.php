<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes;

use yii\redis\ActiveRecord;

final class ShapeSession extends ActiveRecord
{
    /**
     * @return array{'id', 'token'}
     */
    public function attributes(): array
    {
        return ['id', 'token'];
    }
}
