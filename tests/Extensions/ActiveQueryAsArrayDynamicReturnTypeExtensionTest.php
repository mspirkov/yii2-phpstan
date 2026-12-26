<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions;

final class ActiveQueryAsArrayDynamicReturnTypeExtensionTest extends AbstractTestCase
{
    public static function dataFiles(): iterable
    {
        yield 'code' => [__DIR__ . '/Data/ActiveQueryAsArray/code.php'];
        yield 'joins' => [__DIR__ . '/Data/ActiveQueryAsArray/joins.php'];
        yield 'relations' => [__DIR__ . '/Data/ActiveQueryAsArray/relations.php'];
        yield 'relation callbacks' => [__DIR__ . '/Data/ActiveQueryAsArray/relation-callbacks.php'];
        yield 'virtual properties' => [__DIR__ . '/Data/ActiveQueryAsArray/virtual-properties.php'];
    }

    protected static function getAdditionalConfigFile(): string
    {
        return __DIR__ . '/Config/ActiveQueryAsArray/config.neon';
    }
}
