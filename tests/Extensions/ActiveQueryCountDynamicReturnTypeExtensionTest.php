<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ActiveQueryCountDynamicReturnTypeExtensionTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'connections' => [__DIR__ . '/Data/ActiveQueryCount/app/connections.php'];
        yield 'queries' => [__DIR__ . '/Data/ActiveQueryCount/app/queries.php'];
        yield 'shared' => [__DIR__ . '/Data/ActiveQueryCount/shared/code.php'];
        yield 'unscoped' => [__DIR__ . '/Data/ActiveQueryCount/unscoped.php'];
    }

    protected static function getAdditionalConfigFile(): string
    {
        return __DIR__ . '/Config/ActiveQueryCount/config.neon';
    }
}
