<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Analyzers;

use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;

/**
 * The scope that PHPStan passes to extensions, for a mock of both interfaces.
 */
interface TrackingScope extends DependencyTracker, Scope {}
