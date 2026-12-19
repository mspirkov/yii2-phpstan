<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers;

use MSpirkov\Yii2\PHPStan\Analyzers\PathAnalyzer;
use PHPStan\Testing\PHPStanTestCase;
use yii\base\InvalidConfigException;

final class PathAnalyzerTest extends PHPStanTestCase
{
    private const DIRECTORY = __DIR__ . '/Data/PathAnalyzer';

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/' . uniqid('mspirkov-yii2-phpstan-', true);
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $files = glob($this->directory . '/*.php');
        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [
            __DIR__ . '/../../extension.neon',
        ]);
    }

    public function testResolveRealPaths(): void
    {
        $realPaths = $this->getAnalyzer()->resolveRealPaths([
            self::DIRECTORY . '/modules/user',
            self::DIRECTORY . '/modules/admin/../user/models/code.php',
            self::DIRECTORY . '/modules/*/controllers',
        ], 'mspirkovYii2.test');

        self::assertSame([
            self::DIRECTORY . '/modules/user',
            self::DIRECTORY . '/modules/user/models/code.php',
            self::DIRECTORY . '/modules/admin/controllers',
            self::DIRECTORY . '/modules/user/controllers',
        ], $realPaths);
    }

    /**
     * @dataProvider dataMissingPaths
     */
    public function testMissingPath(string $path): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage(sprintf('Path "%s" of the "mspirkovYii2.test" parameter does not exist.', $path));

        $this->getAnalyzer()->resolveRealPaths([$path], 'mspirkovYii2.test');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dataMissingPaths(): iterable
    {
        yield 'literal path' => ['missing/path'];
        yield 'pattern matching nothing' => [self::DIRECTORY . '/modules/*/missing'];
    }

    public function testPatternSkipsBrokenSymlinks(): void
    {
        touch($this->directory . '/main.php');
        symlink($this->directory . '/missing.php', $this->directory . '/broken.php');

        $realPaths = $this->getAnalyzer()->resolveRealPaths([$this->directory . '/*.php'], 'mspirkovYii2.test');

        self::assertSame([realpath($this->directory . '/main.php')], $realPaths);
    }

    /**
     * @param array<int, list<string>> $pathLists
     * @param list<int> $expectedIndexes
     *
     * @dataProvider dataClosestPathIndexes
     */
    public function testFindClosestPathIndexes(string $file, array $pathLists, array $expectedIndexes): void
    {
        self::assertSame($expectedIndexes, $this->getAnalyzer()->findClosestPathIndexes($file, $pathLists));
    }

    /**
     * @return iterable<string, array{string, array<int, list<string>>, list<int>}>
     */
    public static function dataClosestPathIndexes(): iterable
    {
        $modules = self::DIRECTORY . '/modules';
        $file = $modules . '/user/models/code.php';

        yield 'most specific path' => [$file, [[$modules], [$modules . '/admin', $modules . '/user']], [1]];
        yield 'same path in several lists' => [$file, [[$modules . '/user'], [$modules], [$modules . '/user']], [0, 2]];
        yield 'file itself' => [$file, [[$modules . '/user'], [$file]], [1]];
        yield 'name prefix that is no parent' => [$file, [[$modules . '/user/model']], []];
        yield 'outside the paths' => [$file, [[$modules . '/admin']], []];
        yield 'file path resolved' => [$modules . '/admin/../user/models/code.php', [[$modules . '/user']], [0]];
        yield 'missing file' => [$modules . '/user/missing.php', [[$modules . '/user']], [0]];
    }

    private function getAnalyzer(): PathAnalyzer
    {
        return self::getContainer()->getByType(PathAnalyzer::class);
    }
}
