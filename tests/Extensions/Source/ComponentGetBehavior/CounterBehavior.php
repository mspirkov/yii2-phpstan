<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\base\Behavior;
use yii\base\Component;

/**
 * @extends Behavior<Component>
 */
class CounterBehavior extends Behavior
{
    public int $count = 0;
}
