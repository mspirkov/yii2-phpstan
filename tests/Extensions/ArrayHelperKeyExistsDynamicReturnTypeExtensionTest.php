<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ArrayHelperKeyExistsDynamicReturnTypeExtensionTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'returnType' => [__DIR__ . '/Data/ArrayHelperKeyExists/returnType.php'];
    }

    protected static function getAdditionalConfigFile(): ?string
    {
        return null;
    }
}
