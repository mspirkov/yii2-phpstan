<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute;

/**
 * @property int $views
 */
final class OverridingPost extends BasePost
{
    public function getAttribute($name)
    {
        return (string) parent::getAttribute($name);
    }
}
