<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ArrayHelperGetValueDynamicReturnTypeExtensionTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'code' => [__DIR__ . '/Data/ArrayHelperGetValue/code.php'];
        yield 'PHPDoc final helper' => [__DIR__ . '/Data/ArrayHelperGetValue/Helpers/DocFinalArrayHelper.php'];
        yield 'final helper' => [__DIR__ . '/Data/ArrayHelperGetValue/Helpers/FinalArrayHelper.php'];
        yield 'keyExists() overriding helper' => [
            __DIR__ . '/Data/ArrayHelperGetValue/Helpers/KeyExistsOverridingArrayHelper.php',
        ];

        yield 'open helper' => [__DIR__ . '/Data/ArrayHelperGetValue/Helpers/OpenArrayHelper.php'];
        yield 'application' => [__DIR__ . '/Data/ArrayHelperGetValue/application/application.php'];
    }

    protected static function getAdditionalConfigFile(): string
    {
        return __DIR__ . '/Config/ArrayHelperGetValue/config.neon';
    }
}
