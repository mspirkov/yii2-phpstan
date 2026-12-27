<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ActiveRecordGetAttribute;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute\Article;

use function PHPStan\Testing\assertType;

final class Comment extends Article
{
    public function read(): void
    {
        assertType('string', $this->getAttribute('id'));
    }
}
