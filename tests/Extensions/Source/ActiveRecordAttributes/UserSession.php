<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes;

final class UserSession extends Session
{
    public function attributes(): array
    {
        return array_merge(parent::attributes(), ['user_id']);
    }
}
