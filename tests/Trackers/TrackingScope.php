<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Trackers;

use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\NodeCallbackInvoker;
use PHPStan\Analyser\Scope;

/**
 * The scope that PHPStan passes to extensions, for a mock of all its interfaces.
 */
interface TrackingScope extends CollectedDataEmitter, DependencyTracker, NodeCallbackInvoker, Scope {}
