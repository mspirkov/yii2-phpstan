<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Trackers\Source;

final class ExtendedConstantPost extends ConstantPost
{
    public function behaviors(): array
    {
        return array_merge(parent::behaviors(), []);
    }
}
