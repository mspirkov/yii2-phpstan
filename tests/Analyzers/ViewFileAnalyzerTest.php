<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers;

use MSpirkov\Yii2\PHPStan\Analyzers\ViewFileAnalyzer;
use MSpirkov\Yii2\PHPStan\Tests\Trackers\TrackingScope;
use PHPStan\Testing\PHPStanTestCase;

final class ViewFileAnalyzerTest extends PHPStanTestCase
{
    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [
            __DIR__ . '/../../extension.neon',
        ]);
    }

    public function testRelativeViewOutsideViewsDirectoryIsSkipped(): void
    {
        self::assertNull($this->getAnalyzer()->findRenderedViewProblem(
            '/tmp/no-such-directory/page.php',
            '_missing',
            $this->createMock(TrackingScope::class)
        ));
    }

    public function testLookedUpViewIsTracked(): void
    {
        $module = '/tmp/no-such-module';
        $scope = $this->createMock(TrackingScope::class);
        $scope->expects(self::once())->method('trackFileDependency')->with($module . '/views/site/_missing.php');

        // `/...` names are resolved only next to the controllers of a module
        $scope->expects(self::exactly(2))->method('trackDirectoryDependency')->withConsecutive(
            [$module . '/controllers'],
            [$module . '/Controllers']
        );

        self::assertNotNull(
            $this->getAnalyzer()->findRenderedViewProblem($module . '/views/site/index.php', '_missing', $scope)
        );
    }

    private function getAnalyzer(): ViewFileAnalyzer
    {
        return self::getContainer()->getByType(ViewFileAnalyzer::class);
    }
}
