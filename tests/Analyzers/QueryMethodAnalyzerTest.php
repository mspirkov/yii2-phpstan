<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers;

use MSpirkov\Yii2\PHPStan\Analyzers\QueryMethodAnalyzer;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\ArchivedOrderReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\Order;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\OrderReader;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\TrackingScope;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;

final class QueryMethodAnalyzerTest extends PHPStanTestCase
{
    public function testTracksTheFilesOfTheMethodBodies(): void
    {
        $analyzer = self::getContainer()->getByType(QueryMethodAnalyzer::class);
        $reflectionProvider = self::createReflectionProvider();
        $readerClass = $reflectionProvider->getClass(ArchivedOrderReader::class);
        $orderClass = $reflectionProvider->getClass(Order::class);

        // The second file gets the result from the cache of the analyzer, but depends on the same bodies
        foreach (['first', 'second'] as $analysedFile) {
            $trackedFiles = [];
            $scope = $this->createMock(TrackingScope::class);
            $scope->method('trackFileDependency')->willReturnCallback(
                static function (string $file) use (&$trackedFiles): void {
                    $trackedFiles[] = $file;
                }
            );

            // The body calls a method that the parent class declares
            self::assertNotNull($analyzer->resolveQuery($readerClass, 'fromThis', $orderClass, $scope));
            self::assertSame([
                (new ReflectionClass(ArchivedOrderReader::class))->getFileName(),
                (new ReflectionClass(OrderReader::class))->getFileName(),
            ], $trackedFiles, $analysedFile);
        }
    }

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [__DIR__ . '/../../extension.neon']);
    }
}
