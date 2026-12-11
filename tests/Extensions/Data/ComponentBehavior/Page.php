<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ComponentBehavior;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentBehavior\Counter;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentBehavior\Logger;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentBehavior\Post;

use function PHPStan\Testing\assertType;

final class Page extends Post
{
    public function count(): void
    {
        $this->attachBehavior('counter', Counter::class);

        assertType('$this(' . self::class . ')&' . self::class . '&behaviors(counter: ' . Counter::class . ')', $this);
        assertType('int', $this->increment());
        assertType('bool', $this->publish());

        $this->attachBehavior('logger', Logger::class);
        $this->detachBehavior('counter');

        assertType('$this(' . self::class . ')&' . self::class . '&behaviors(logger: ' . Logger::class . ')', $this);

        $this->detachBehaviors();

        assertType('$this(' . self::class . ')', $this);
    }
}
