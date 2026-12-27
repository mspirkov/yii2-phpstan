<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes;

final class ExtendedPost extends Post
{
    public function attributes(): array
    {
        return array_merge(parent::attributes(), ['comments_count']);
    }
}
