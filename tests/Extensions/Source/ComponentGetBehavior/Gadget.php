<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\base\Component;
use yii\behaviors\TimestampBehavior;

class Gadget extends Component
{
    public function behaviors(): array
    {
        return [
            'timestamp' => TimestampBehavior::class,
            'counter' => CounterBehavior::class,
            'value' => ValueBehavior::class,
        ];
    }
}
