<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers;

use Closure;
use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionHandlerAnalyzer;
use MSpirkov\Yii2\PHPStan\Finders\ClosureNodeFinder;
use MSpirkov\Yii2\PHPStan\Tests\Analyzers\Source\DbConnectionHandler\ConnectionEvents;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\TrackingScope;
use PhpParser\Node\Expr\Variable;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;

final class DbConnectionHandlerAnalyzerTest extends PHPStanTestCase
{
    public function testHarmlessHandlers(): void
    {
        $handlers = require __DIR__ . '/Data/DbConnectionHandler/harmless.php';
        self::assertIsArray($handlers);

        $this->assertHandlers(false, $handlers);
    }

    public function testHandlersThatMayChangeAttributes(): void
    {
        $handlers = require __DIR__ . '/Data/DbConnectionHandler/changing.php';
        self::assertIsArray($handlers);

        $this->assertHandlers(true, $handlers);
    }

    public function testHandlerOfAnUnknownObject(): void
    {
        // A config that comes from a closure has the expressions of its unknown values
        $this->assertHandlers(true, ['expression' => [new Variable('events'), 'setSqlMode']]);
    }

    public function testTracksTheFileOfTheMethod(): void
    {
        // The second result comes from the cache of the analyzer, but depends on the same method
        foreach (['first', 'second'] as $analysedFile) {
            $scope = $this->createMock(TrackingScope::class);
            $scope->expects(self::once())
                ->method('trackFileDependency')
                ->with((new ReflectionClass(ConnectionEvents::class))->getFileName());

            $handler = [ConnectionEvents::class, 'setSqlMode'];
            self::assertFalse($this->getAnalyzer()->canChangePdoAttributes($handler, $scope), $analysedFile);
        }
    }

    public function testTracksTheFileOfTheClosure(): void
    {
        // A closure that a class returns, as the hash of the result cache may not have the file of the class
        $handler = ConnectionEvents::createTimeZoneHandler('+00:00');
        foreach (['first', 'second'] as $analysedFile) {
            $scope = $this->createMock(TrackingScope::class);
            $scope->expects(self::once())
                ->method('trackFileDependency')
                ->with((new ReflectionClass(ConnectionEvents::class))->getFileName());

            self::assertFalse($this->getAnalyzer()->canChangePdoAttributes($handler, $scope), $analysedFile);
        }
    }

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [__DIR__ . '/../../extension.neon']);
    }

    /**
     * @param array<mixed> $handlers
     */
    private function assertHandlers(bool $expected, array $handlers): void
    {
        $scope = $this->createMock(TrackingScope::class);
        $closureNodeFinder = self::getContainer()->getByType(ClosureNodeFinder::class);
        foreach ($handlers as $name => $handler) {
            self::assertSame($expected, $this->getAnalyzer()->canChangePdoAttributes($handler, $scope), (string) $name);

            // A config that comes from a closure has the declaration of the handler instead
            $node = $handler instanceof Closure ? $closureNodeFinder->find($handler) : null;
            if ($node !== null) {
                self::assertSame($expected, $this->getAnalyzer()->canChangePdoAttributes($node, $scope), (string) $name);
            }
        }
    }

    private function getAnalyzer(): DbConnectionHandlerAnalyzer
    {
        return self::getContainer()->getByType(DbConnectionHandlerAnalyzer::class);
    }
}
