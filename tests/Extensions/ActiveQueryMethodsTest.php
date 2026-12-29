<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ActiveQueryMethodsTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'code' => [__DIR__ . '/Data/ActiveQueryMethods/code.php'];
        yield 'configs' => [__DIR__ . '/Data/ActiveQueryMethods/configs.php'];
        yield 'query classes' => [__DIR__ . '/Data/ActiveQueryMethods/query-classes.php'];
        yield 'repository' => [__DIR__ . '/Data/ActiveQueryMethods/OrderRepository.php'];
        yield 'generic repository' => [__DIR__ . '/Data/ActiveQueryMethods/BaseRepository.php'];
    }

    protected static function getAdditionalConfigFile(): string
    {
        return __DIR__ . '/Config/ActiveQueryMethods/config.neon';
    }
}
