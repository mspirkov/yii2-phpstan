<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Trackers;

use MSpirkov\Yii2\PHPStan\Resolvers\ComponentGetterResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\ConfigMethodArrayResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\DbConnectionComponentResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryRelationResolver;
use MSpirkov\Yii2\PHPStan\Rules\AssetFileExistenceValidationRule;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\Article;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\GetPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\MergedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\Post;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\ApplicationWithGetter;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\DirectoryAsset;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\Source\InheritingAsset;
use MSpirkov\Yii2\PHPStan\Trackers\FileDependencyTracker;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\File\FileHelper;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use yii\base\Application as BaseApplication;
use yii\base\Component;
use yii\base\Model;
use yii\db\ActiveRecord;
use yii\db\BaseActiveRecord;
use yii\web\Application;

final class FileDependencyTrackerTest extends PHPStanTestCase
{
    /** @var list<string> */
    private array $trackedFiles = [];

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

        return $scope;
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
