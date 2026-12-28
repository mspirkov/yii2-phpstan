<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ActiveQueryColumnDynamicReturnTypeExtensionTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'code' => [__DIR__ . '/Data/ActiveQueryColumn/code.php'];
    }

    protected static function getAdditionalConfigFile(): string
    {
        return __DIR__ . '/Config/ActiveQueryColumn/config.neon';
    }
}
