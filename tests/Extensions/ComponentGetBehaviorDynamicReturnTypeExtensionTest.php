<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ComponentGetBehaviorDynamicReturnTypeExtensionTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'code' => [__DIR__ . '/Data/ComponentGetBehavior/code.php'];
        yield 'this' => [__DIR__ . '/Data/ComponentGetBehavior/Comment.php'];
        yield 'attached' => [__DIR__ . '/Data/ComponentGetBehavior/attached.php'];
        yield 'owner' => [__DIR__ . '/Data/ComponentGetBehavior/owner.php'];
        yield 'shape' => [__DIR__ . '/Data/ComponentGetBehavior/shape.php'];
        yield 'static call' => [__DIR__ . '/Data/ComponentGetBehavior/static-call.php'];
        yield 'unsealed config' => [__DIR__ . '/Data/ComponentGetBehavior/unsealed-config.php'];
    }

    protected static function getAdditionalConfigFile(): ?string
    {
        return null;
    }
}
