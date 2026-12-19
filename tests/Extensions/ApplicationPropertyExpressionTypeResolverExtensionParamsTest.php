<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ApplicationPropertyExpressionTypeResolverExtensionParamsTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'dynamic elements' => [__DIR__ . '/Data/Application/params/web/properties.php'];
        yield 'several configs' => [__DIR__ . '/Data/Application/params/shared/properties.php'];
        yield 'empty params' => [__DIR__ . '/Data/Application/params/empty/properties.php'];
    }

    protected static function getAdditionalConfigFile(): string
    {
        return __DIR__ . '/Config/Application/params.neon';
    }
}
