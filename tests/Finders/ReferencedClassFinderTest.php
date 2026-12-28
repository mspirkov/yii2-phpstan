<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Finders;

use ArrayObject;
use MSpirkov\Yii2\PHPStan\Finders\ReferencedClassFinder;
use MSpirkov\Yii2\PHPStan\Tests\Finders\Source\ChildNames;
use MSpirkov\Yii2\PHPStan\Tests\Finders\Source\OtherNames;
use MSpirkov\Yii2\PHPStan\Tests\Finders\Source\ParentNames;
use PhpParser\ParserFactory;
use PHPStan\Testing\PHPStanTestCase;

final class ReferencedClassFinderTest extends PHPStanTestCase
{
    /**
     * @dataProvider provideCode
     *
     * @param list<string> $expectedClassNames
     */
    public function testFindsClasses(string $code, array $expectedClassNames): void
    {
        $stmts = (new ParserFactory())->createForHostVersion()->parse('<?php ' . $code . ';') ?? [];
        $class = self::createReflectionProvider()->getClass(ChildNames::class);
        $finder = self::getContainer()->getByType(ReferencedClassFinder::class);

        self::assertSame($expectedClassNames, array_values($finder->find($stmts, $class)));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideCode(): iterable
    {
        yield 'constant with the classes in its value' => [
            '\\' . ParentNames::class . '::ID',
            [ParentNames::class, OtherNames::class],
        ];

        yield 'repeated constant' => [
            'self::ID . static::ID',
            [ChildNames::class, OtherNames::class],
        ];

        yield 'parent class' => ['parent::ID', [ParentNames::class, OtherNames::class]];
        yield 'class name' => ['\\' . ParentNames::class . '::class', [ParentNames::class]];
        yield 'missing class' => ['\Missing::ID', ['Missing']];
        yield 'missing constant' => ['\\' . OtherNames::class . '::MISSING', [OtherNames::class]];
        yield 'new, static call and property' => [
            '[new \ArrayObject(), \Yii::getAlias("@app"), \Yii::$app]',
            [ArrayObject::class, 'Yii'],
        ];

        yield 'dynamic class' => ['$class::ID', []];
        yield 'closure body' => ['function () { return self::ID; }', []];
    }

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [__DIR__ . '/../../extension.neon']);
    }
}
