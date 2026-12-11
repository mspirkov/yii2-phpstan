<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ComponentClone;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentClone\Post;

use function PHPStan\Testing\assertType;

class Draft extends Post
{
    public function copy(): void
    {
        $this->detachBehavior('timestamp');

        assertType('static(' . self::class . ')', clone $this);
    }
}
