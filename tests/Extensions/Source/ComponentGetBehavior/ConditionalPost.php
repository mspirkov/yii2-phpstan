<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use yii\behaviors\AttributeTypecastBehavior;
use yii\behaviors\BlameableBehavior;

class ConditionalPost extends Post
{
    public bool $debug = false;

    public function behaviors(): array
    {
        if ($this->debug) {
            return parent::behaviors() + [
                'timestamp' => BlameableBehavior::class,
                'debug' => AttributeTypecastBehavior::class,
            ];
        }

        return [...parent::behaviors(), 'timestamp' => BlameableBehavior::class];
    }
}
