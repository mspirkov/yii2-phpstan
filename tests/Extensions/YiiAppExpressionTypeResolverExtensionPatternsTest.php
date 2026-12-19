<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class YiiAppExpressionTypeResolverExtensionPatternsTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'admin controllers' => [__DIR__ . '/Data/YiiApp/patterns/modules/admin/controllers/code.php'];
        yield 'user controllers' => [__DIR__ . '/Data/YiiApp/patterns/modules/user/controllers/code.php'];
        yield 'user models' => [__DIR__ . '/Data/YiiApp/patterns/modules/user/models/code.php'];
    }

    protected static function getAdditionalConfigFile(): string
    {
        return __DIR__ . '/Config/YiiApp/patterns.neon';
    }
}
