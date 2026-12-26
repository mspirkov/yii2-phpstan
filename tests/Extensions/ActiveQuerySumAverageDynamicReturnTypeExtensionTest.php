<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ActiveQuerySumAverageDynamicReturnTypeExtensionTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'code' => [__DIR__ . '/Data/ActiveQuerySumAverage/code.php'];
    }

    protected static function getAdditionalConfigFile(): string
    {
        return __DIR__ . '/Config/ActiveQuerySumAverage/config.neon';
    }
}
