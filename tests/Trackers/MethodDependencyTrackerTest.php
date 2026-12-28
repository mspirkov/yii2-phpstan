<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Trackers;

use MSpirkov\Yii2\PHPStan\Resolvers\ComponentGetterResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\ConfigMethodArrayResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\DbConnectionComponentResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\QueryRelationResolver;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\Article;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\GetPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\Application\ShopApplication;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\MergedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior\Post;
use MSpirkov\Yii2\PHPStan\Trackers\MethodDependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use yii\base\Application as BaseApplication;
use yii\base\Component;
use yii\base\Model;
use yii\db\ActiveRecord;
use yii\db\BaseActiveRecord;
use yii\web\Application;

final class MethodDependencyTrackerTest extends PHPStanTestCase
{
    /** @var list<string|false> */
    private array $trackedFiles = [];

    public function testTracksTheClassesDownToTheDeclaringOne(): void
    {
        (new MethodDependencyTracker())->track($this->getClass(ShopApplication::class), 'getDb', $this->createScope());

        $this->assertTrackedClasses([ShopApplication::class, Application::class, BaseApplication::class]);
    }

    public function testIgnoresScopeWithoutTracking(): void
    {
        $scope = $this->createMock(Scope::class);
        $scope->expects(self::never())->method(self::anything());

        (new MethodDependencyTracker())->track($this->getClass(ShopApplication::class), 'getDb', $scope);
    }

    public function testComponentGetterIsTracked(): void
    {
        $resolver = self::getContainer()->getByType(ComponentGetterResolver::class);
        $class = $this->getClass(ShopApplication::class);

        // The second result comes from the cache of the resolver, but depends on the same method
        $resolver->resolve($class, 'getPayments', $this->createScope());
        $resolver->resolve($class, 'getPayments', $this->createScope());

        $this->assertTrackedClasses([ShopApplication::class, ShopApplication::class]);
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

    private function getClass(string $className): ClassReflection
    {
        return self::createReflectionProvider()->getClass($className);
    }

    private function createScope(): Scope
    {
        $scope = $this->createMock(TrackingScope::class);
        $scope->method('trackFileDependency')->willReturnCallback(function (string $file): void {
            $this->trackedFiles[] = realpath($file);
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
        ), $this->trackedFiles);
    }
}
