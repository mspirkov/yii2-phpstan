<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ActiveQueryTrustedMethodsTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'code' => [__DIR__ . '/Data/TrustedActiveQuery/code.php'];
        yield 'repository' => [__DIR__ . '/Data/TrustedActiveQuery/OrderRepository.php'];
        yield 'generic repository' => [__DIR__ . '/Data/TrustedActiveQuery/BaseRepository.php'];
    }

    protected static function getAdditionalConfigFile(): string
    {
        return __DIR__ . '/Config/TrustedActiveQuery/config.neon';
    }
}
