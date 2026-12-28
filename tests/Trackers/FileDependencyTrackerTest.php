<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Trackers;

use MSpirkov\Yii2\PHPStan\Analyzers\QueryMethodAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ComponentGetterResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\ConfigMethodArrayResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\DbConnectionComponentResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryRelationResolver;
use MSpirkov\Yii2\PHPStan\Rules\AssetFileExistenceValidationRule;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\Article;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\GetPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\ModelReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\MergedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\Post;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\ApplicationWithGetter;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\ComponentNames;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\ConstantPost;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\DirectoryAsset;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\ExtendedConstantPost;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\InheritingAsset;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\QueryNames;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\SharedNames;
use MSpirkov\Yii2\PHPStan\Trackers\FileDependencyTracker;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\File\FileHelper;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use yii\base\Application as BaseApplication;
use yii\base\Behavior;
use yii\base\Component;
use yii\base\Model;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\BaseActiveRecord;
use yii\web\Application;

final class FileDependencyTrackerTest extends PHPStanTestCase
{
    /** @var list<string> */
    private array $trackedFiles = [];

    /** @var list<string> */
    private array $trackedClassNames = [];

    public function testTracksTheClassesDownToTheDeclaringOne(): void
    {
        $this->getTracker()->trackMethod($this->getClass(ApplicationWithGetter::class), 'getDb', $this->createScope());

        $this->assertTrackedClasses([ApplicationWithGetter::class, Application::class, BaseApplication::class]);
    }

    public function testPropertyIsTrackedDownToTheDeclaringClass(): void
    {
        $class = $this->getClass(ApplicationWithGetter::class);
        $this->getTracker()->trackProperty($class, 'defaultRoute', $this->createScope());

        $this->assertTrackedClasses([ApplicationWithGetter::class, Application::class]);
    }

    public function testRelativePathIsTrackedAsAbsolute(): void
    {
        $this->getTracker()->trackFile('tests/bootstrap.php', $this->createScope());

        $absolutePath = self::getContainer()->getByType(FileHelper::class)->absolutizePath('tests/bootstrap.php');
        self::assertNotSame('tests/bootstrap.php', $absolutePath);
        self::assertSame([$absolutePath], $this->trackedFiles);
    }

    public function testAssetBundleIsTrackedWithItsFiles(): void
    {
        $class = $this->getClass(InheritingAsset::class);
        $rule = self::getContainer()->getByType(AssetFileExistenceValidationRule::class);
        $rule->processNode(new InClassNode(new Class_('InheritingAsset'), $class), $this->createScope());

        $trackedFiles = array_map('realpath', $this->trackedFiles);
        self::assertContains((new ReflectionClass(DirectoryAsset::class))->getFileName(), $trackedFiles);
        self::assertContains(__FILE__, $trackedFiles);
    }

    public function testIgnoresScopeWithoutTracking(): void
    {
        $scope = $this->createMock(Scope::class);
        $scope->expects(self::never())->method(self::anything());

        $this->getTracker()->trackMethod($this->getClass(ApplicationWithGetter::class), 'getDb', $scope);
    }

    public function testComponentGetterIsTracked(): void
    {
        $resolver = self::getContainer()->getByType(ComponentGetterResolver::class);
        $class = $this->getClass(ApplicationWithGetter::class);

        // The second result comes from the cache of the resolver, but depends on the same method
        $resolver->resolve($class, 'getPayments', $this->createScope());
        $resolver->resolve($class, 'getPayments', $this->createScope());

        $this->assertTrackedClasses([ApplicationWithGetter::class, ApplicationWithGetter::class]);
    }

    public function testGetDbOfModelIsTracked(): void
    {
        $resolver = self::getContainer()->getByType(DbConnectionComponentResolver::class);
        $class = $this->getClass(GetPost::class);

        // The second result comes from the cache of the resolver, but depends on the same method
        $resolver->resolveModel($class, $this->createScope());
        $resolver->resolveModel($class, $this->createScope());

        $this->assertTrackedClasses([GetPost::class, GetPost::class]);
    }

    public function testRelationGetterIsTracked(): void
    {
        $resolver = self::getContainer()->getByType(QueryRelationResolver::class);
        $resolver->resolveGetter($this->getClass(Article::class), 'author', $this->createScope());

        $this->assertTrackedClasses([Article::class]);
    }

    public function testConfigMethodIsTrackedWithItsParents(): void
    {
        $resolver = self::getContainer()->getByType(ConfigMethodArrayResolver::class);
        $class = $this->getClass(MergedPost::class);

        // The second result comes from the cache of the resolver, but depends on the same methods
        $resolver->resolve($class, 'behaviors', $this->createScope());
        $resolver->resolve($class, 'behaviors', $this->createScope());

        $classNames = [MergedPost::class, Post::class, ActiveRecord::class, BaseActiveRecord::class, Model::class, Component::class];
        $this->assertTrackedClasses(array_merge($classNames, $classNames));
    }

    public function testClassesInComponentGetterAreTracked(): void
    {
        $resolver = self::getContainer()->getByType(ComponentGetterResolver::class);
        $class = $this->getClass(ApplicationWithGetter::class);

        $this->assertReferencedClassesOfEachCall(
            [ComponentNames::class],
            static fn(Scope $scope) => $resolver->resolve($class, 'getNamedDb', $scope)
        );
    }

    public function testClassesInGetDbOfModelAreTracked(): void
    {
        $resolver = self::getContainer()->getByType(DbConnectionComponentResolver::class);
        $class = $this->getClass(ConstantPost::class);

        $this->assertReferencedClassesOfEachCall(
            [ComponentNames::class, 'Yii'],
            static fn(Scope $scope) => $resolver->resolveModel($class, $scope)
        );
    }

    public function testClassesInConfigMethodAreTracked(): void
    {
        $resolver = self::getContainer()->getByType(ConfigMethodArrayResolver::class);

        // The child class gets the classes that the method of its parent refers to
        foreach ([ExtendedConstantPost::class, ConstantPost::class] as $className) {
            $class = $this->getClass($className);

            $this->assertReferencedClassesOfEachCall(
                $className === ConstantPost::class
                    ? [Behavior::class, ComponentNames::class, SharedNames::class]
                    : [Behavior::class, ComponentNames::class, ConstantPost::class, SharedNames::class],
                static fn(Scope $scope) => $resolver->resolve($class, 'behaviors', $scope)
            );
        }
    }

    public function testClassesInQueryMethodAreTracked(): void
    {
        $analyzer = self::getContainer()->getByType(QueryMethodAnalyzer::class);
        $class = $this->getClass(ConstantPost::class);

        $this->assertReferencedClassesOfEachCall(
            [ActiveQuery::class, ConstantPost::class, QueryNames::class, 'Yii'],
            static fn(Scope $scope) => $analyzer->resolveQuery($class, 'findActive', $class, $scope)
        );
    }

    public function testModelInPropertyTypeIsTracked(): void
    {
        $analyzer = self::getContainer()->getByType(QueryMethodAnalyzer::class);
        $class = $this->getClass(ModelReader::class);
        $modelClass = $this->getClass(ConstantPost::class);

        $this->assertReferencedClassesOfEachCall(
            [ActiveRecord::class],
            static fn(Scope $scope) => $analyzer->resolveQuery($class, 'found', $modelClass, $scope)
        );
    }

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [__DIR__ . '/../../extension.neon']);
    }

    private function getTracker(): FileDependencyTracker
    {
        return self::getContainer()->getByType(FileDependencyTracker::class);
    }

    private function getClass(string $className): ClassReflection
    {
        return self::createReflectionProvider()->getClass($className);
    }

    private function createScope(): TrackingScope
    {
        $scope = $this->createMock(TrackingScope::class);
        $scope->method('trackFileDependency')->willReturnCallback(function (string $file): void {
            $this->trackedFiles[] = $file;
        });

        $scope->method('trackClassDependency')->willReturnCallback(function (string $className): void {
            $this->trackedClassNames[] = $className;
        });

        return $scope;
    }

    /**
     * Calls the resolver for two analysed files: the second one gets the result from its cache, but depends on the same
     * classes.
     *
     * @param list<string> $classNames in any order
     * @param callable(Scope): mixed $resolve
     */
    private function assertReferencedClassesOfEachCall(array $classNames, callable $resolve): void
    {
        sort($classNames);
        foreach (['first', 'second'] as $analysedFile) {
            $this->trackedClassNames = [];
            self::assertNotNull($resolve($this->createScope()), $analysedFile);

            sort($this->trackedClassNames);
            self::assertSame($classNames, $this->trackedClassNames, $analysedFile);
        }
    }

    /**
     * @param list<class-string> $classNames
     */
    private function assertTrackedClasses(array $classNames): void
    {
        self::assertSame(array_map(
            static fn(string $className) => realpath((string) (new ReflectionClass($className))->getFileName()),
            $classNames
        ), array_map('realpath', $this->trackedFiles));
    }
}
