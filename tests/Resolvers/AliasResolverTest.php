<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Resolvers;

use MSpirkov\Yii2\PHPStan\Resolvers\AliasResolver;
use PHPStan\Testing\PHPStanTestCase;

final class AliasResolverTest extends PHPStanTestCase
{
    private const DIRECTORY = __DIR__ . '/Data/AliasResolver';

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [
            __DIR__ . '/../../extension.neon',
            __DIR__ . '/Config/AliasResolver/config.neon',
        ]);
    }

    public function testResolveForCodeInPatternPaths(): void
    {
        $resolved = ['path' => 'tests/Resolvers/Data/AliasResolver/web/css/site.css', 'alias' => '@webroot'];

        self::assertSame($resolved, $this->getResolver()->resolve('@webroot/css/site.css', self::DIRECTORY . '/modules/admin/controllers/code.php'));
        self::assertSame($resolved, $this->getResolver()->resolve('@webroot/css/site.css', self::DIRECTORY . '/modules/user/controllers/code.php'));
        self::assertNull($this->getResolver()->resolve('@webroot/css/site.css', self::DIRECTORY . '/modules/user/models/code.php'));
    }

    private function getResolver(): AliasResolver
    {
        return self::getContainer()->getByType(AliasResolver::class);
    }
}
