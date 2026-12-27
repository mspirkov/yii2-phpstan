<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute;

use yii\base\Behavior;

final class CounterBehavior extends Behavior
{
    public int $counter = 0;
}
