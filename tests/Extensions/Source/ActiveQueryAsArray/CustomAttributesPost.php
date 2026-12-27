<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

/**
 * @property int $comments_count
 */
final class CustomAttributesPost extends BasePost
{
    public function attributes(): array
    {
        return array_merge(parent::attributes(), ['comments_count']);
    }
}
