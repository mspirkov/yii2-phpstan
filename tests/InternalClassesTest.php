<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use RuntimeException;

/**
 * Checks that every class in `src/` is marked `@internal`.
 */
final class InternalClassesTest extends TestCase
{
    private const SOURCE_DIRECTORY = __DIR__ . '/../src';

    private const ROOT_NAMESPACE = 'MSpirkov\\Yii2\\PHPStan\\';

    /**
     * @dataProvider provideClasses
     *
     * @param class-string $className
     */
    public function testClassIsMarkedInternal(string $className): void
    {
        $docComment = (string) (new ReflectionClass($className))->getDocComment();

        self::assertMatchesRegularExpression(
            '~^\h*(?:/\*\*|\*)\h*@internal(?=\s|\*/|$)~m',
            $docComment,
            $className . ' must be marked @internal.'
        );
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function provideClasses(): array
    {
        $flags = FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_SELF;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::SOURCE_DIRECTORY, $flags));

        $classes = [];
        foreach ($files as $file) {
            if (!$file instanceof RecursiveDirectoryIterator || $file->getExtension() !== 'php') {
                continue;
            }

            // PSR-4 maps the path under `src/` to the class name under the root namespace
            $relativePath = substr($file->getSubPathname(), 0, -4) . '';
            $className = self::ROOT_NAMESPACE . str_replace(DIRECTORY_SEPARATOR, '\\', $relativePath);
            if (!class_exists($className)) {
                throw new RuntimeException('Failed to load the class "' . $className . '" from "' . $file->getPathname() . '".');
            }

            $classes[$relativePath] = [$className];
        }

        ksort($classes);

        return $classes;
    }
}
