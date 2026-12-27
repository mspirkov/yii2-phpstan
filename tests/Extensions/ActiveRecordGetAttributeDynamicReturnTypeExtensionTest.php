<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ActiveRecordGetAttributeDynamicReturnTypeExtensionTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'code' => [__DIR__ . '/Data/ActiveRecordGetAttribute/code.php'];
        yield 'this' => [__DIR__ . '/Data/ActiveRecordGetAttribute/Comment.php'];
    }

    protected static function getAdditionalConfigFile(): ?string
    {
        return null;
    }
}
