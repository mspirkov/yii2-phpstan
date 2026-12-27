<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ActiveRecordAttributesDynamicReturnTypeExtensionTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'code' => [__DIR__ . '/Data/ActiveRecordAttributes/code.php'];
        yield 'this' => [__DIR__ . '/Data/ActiveRecordAttributes/Comment.php'];
    }

    protected static function getAdditionalConfigFile(): ?string
    {
        return null;
    }
}
