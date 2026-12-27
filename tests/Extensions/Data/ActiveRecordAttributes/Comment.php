<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ActiveRecordAttributes;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes\Article;

use function PHPStan\Testing\assertType;

/**
 * @property string $text
 */
final class Comment extends Article
{
    public function read(): void
    {
        assertType("non-empty-list<'id'|'status'|'text'>", $this->attributes());
    }
}
