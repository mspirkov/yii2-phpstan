<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers;

use MSpirkov\Yii2\PHPStan\Analyzers\AliasAnalyzer;
use PHPStan\Testing\PHPStanTestCase;

final class AliasAnalyzerTest extends PHPStanTestCase
{
    private const DIRECTORY = __DIR__ . '/Data/AliasAnalyzer';

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [
            __DIR__ . '/../../extension.neon',
            __DIR__ . '/Config/AliasAnalyzer/config.neon',
        ]);
    }

    public function testResolveForCodeInPatternPaths(): void
    {
        $resolved = ['path' => 'tests/Analyzers/Data/AliasAnalyzer/web/css/site.css', 'alias' => '@webroot'];

        self::assertSame($resolved, $this->getAnalyzer()->resolve('@webroot/css/site.css', self::DIRECTORY . '/modules/admin/controllers/code.php'));
        self::assertSame($resolved, $this->getAnalyzer()->resolve('@webroot/css/site.css', self::DIRECTORY . '/modules/user/controllers/code.php'));
        self::assertNull($this->getAnalyzer()->resolve('@webroot/css/site.css', self::DIRECTORY . '/modules/user/models/code.php'));
    }

    private function getAnalyzer(): AliasAnalyzer
    {
        return self::getContainer()->getByType(AliasAnalyzer::class);
    }
}
