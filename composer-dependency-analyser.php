<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

// PHPStan loads the packages bundled in its PHAR (e.g. `nikic/php-parser`) from there, before the project's autoloader,
// so they are loaded the same way here and attributed to `phpstan/phpstan`: the `require-dev` copy serves only the tests
Phar::loadPhar(__DIR__ . '/vendor/phpstan/phpstan/phpstan.phar', 'phpstan.phar');
require_once 'phar://phpstan.phar/preload.php';

// The Composer autoloader doesn't know the `Yii` class
require_once __DIR__ . '/vendor/yiisoft/yii2/Yii.php';

return (new Configuration())
    // Test fixtures: PHPStan analyses them, but they are never executed.
    ->addPathRegexToExclude('~^' . preg_quote(__DIR__, '~') . '/tests/[^/]+/Data/~')
    // Classes declared in the test fixtures, which are not autoloadable.
    ->ignoreUnknownClassesRegex('~^MSpirkov\\\\Yii2\\\\PHPStan\\\\Tests\\\\~')

    // Optional integrations: their classes are referenced only by name, so these packages may be absent.
    ->ignoreErrorsOnPackages(
        ['mspirkov/yii2-db', 'yiisoft/yii2-mongodb', 'yiisoft/yii2-redis'],
        [ErrorType::DEV_DEPENDENCY_IN_PROD],
    );
