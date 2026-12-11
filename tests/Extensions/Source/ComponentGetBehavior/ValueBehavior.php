<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\base\Behavior;
use yii\base\Component;

/**
 * @template T of Component = Component
 * @template TValue = string
 *
 * @extends Behavior<T>
 */
class ValueBehavior extends Behavior
{
    /** @var TValue|null */
    public $value;
}
