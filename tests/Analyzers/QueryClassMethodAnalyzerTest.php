<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers;

use MSpirkov\Yii2\PHPStan\Analyzers\QueryClassMethodAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryMethodAnalyzer;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\BaseTaskQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\Task;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\TaskQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\TaskReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\UnclearTaskQuery;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\TrackingScope;
use PHPStan\Analyser\Scope;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ObjectType;
use ReflectionClass;

final class QueryClassMethodAnalyzerTest extends PHPStanTestCase
{
    public function testTracksTheFilesOfTheMethodBodies(): void
    {
        $analyzer = self::getContainer()->getByType(QueryClassMethodAnalyzer::class);

        // The body calls the method of the parent class
        $this->assertTrackedFilesOfEachCall(
            [TaskQuery::class, BaseTaskQuery::class],
            static fn(Scope $scope) => self::assertNotNull(
                $analyzer->resolveMethod(new ObjectType(TaskQuery::class), 'extended', $scope)
            )
        );
    }

    public function testTracksTheFilesOfTheMethodThatIsNotPlain(): void
    {
        $analyzer = self::getContainer()->getByType(QueryClassMethodAnalyzer::class);

        $this->assertTrackedFilesOfEachCall(
            [UnclearTaskQuery::class, BaseTaskQuery::class],
            static fn(Scope $scope) => self::assertNull(
                $analyzer->resolveMethod(new ObjectType(UnclearTaskQuery::class), 'callingUnclearParent', $scope)
            )
        );
    }

    public function testMethodOfAnotherClassIsNotPlain(): void
    {
        $analyzer = self::getContainer()->getByType(QueryClassMethodAnalyzer::class);

        $this->assertTrackedFilesOfEachCall(
            [],
            static fn(Scope $scope) => self::assertNull(
                $analyzer->resolveMethod(new ObjectType(TaskReader::class), 'active', $scope)
            )
        );
    }

    public function testMethodThatCreatesTheQueryDependsOnTheQueryClass(): void
    {
        $analyzer = self::getContainer()->getByType(QueryMethodAnalyzer::class);
        $reflectionProvider = self::createReflectionProvider();
        $readerClass = $reflectionProvider->getClass(TaskReader::class);
        $taskClass = $reflectionProvider->getClass(Task::class);

        $this->assertTrackedFilesOfEachCall(
            [TaskReader::class, Task::class, TaskQuery::class],
            static fn(Scope $scope) => self::assertNotNull(
                $analyzer->resolveQuery($readerClass, 'active', $taskClass, $scope)
            )
        );
    }

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [__DIR__ . '/../../extension.neon']);
    }

    /**
     * Calls the analyzer for two analysed files: the second one gets the result from its cache, but depends on the same
     * bodies.
     *
     * @param list<class-string> $classNames
     * @param callable(Scope): void $resolve
     */
    private function assertTrackedFilesOfEachCall(array $classNames, callable $resolve): void
    {
        foreach (['first', 'second'] as $analysedFile) {
            $trackedFiles = [];
            $scope = $this->createMock(TrackingScope::class);
            $scope->method('trackFileDependency')->willReturnCallback(
                static function (string $file) use (&$trackedFiles): void {
                    $trackedFiles[] = $file;
                }
            );

            $resolve($scope);
            self::assertSame(array_map(
                static fn(string $className) => (new ReflectionClass($className))->getFileName(),
                $classNames
            ), $trackedFiles, $analysedFile);
        }
    }
}
