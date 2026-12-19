<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\RedirectUsageValidationRule;

/**
 * @extends AbstractTestCase<RedirectUsageValidationRule>
 */
final class RedirectUsageValidationRuleTest extends AbstractTestCase
{
    public function testRule(): void
    {
        $this->analyse(
            [self::getDataFilePath('code')],
            [
                [$this->beforeHookError('redirect', 'beforeAction'), 19],
                [$this->beforeHookError('goHome', 'beforeAction'), 23],
                [$this->actionError('redirect'), 33],
                [$this->actionError('redirect'), 42],
                [$this->actionError('goBack'), 50],
                [$this->actionError('refresh'), 59],
                [$this->actionError('redirect'), 67],
                [$this->actionError('redirect'), 75],
                [$this->actionError('redirect'), 85],
                [$this->actionError('redirect'), 95],
                [$this->actionError('Redirect'), 104],
                [$this->actionError('redirect'), 110],
                [$this->actionError('redirect'), 118],
                [$this->actionError('redirect'), 125],
                [$this->actionError('refresh'), 132],
            ],
        );
    }

    public function testActionClasses(): void
    {
        $this->analyse(
            [self::getDataFilePath('action')],
            [
                [$this->beforeHookError('goHome', 'beforeRun'), 17],
                [$this->actionError('redirect'), 25],
                [$this->beforeHookError('goHome', 'beforeRun'), 37],
                [$this->actionError('redirect'), 45],
            ],
        );
    }

    public function testModulesAndFilters(): void
    {
        $this->analyse(
            [self::getDataFilePath('module-filter')],
            [
                [$this->beforeHookError('redirect', 'beforeAction'), 17],
                [$this->beforeHookError('redirect', 'beforeAction'), 33],
                [$this->beforeHookError('goHome', 'beforeAction'), 38],
            ],
        );
    }

    protected static function getRuleClass(): string
    {
        return RedirectUsageValidationRule::class;
    }

    private function actionError(string $method): string
    {
        return sprintf(
            '%1$s() does not stop the action, so the code after it still runs. Return the result of %1$s() instead.',
            $method
        );
    }

    private function beforeHookError(string $method, string $hook): string
    {
        return sprintf(
            '%1$s() does not cancel the action, so it still runs unless %2$s() returns false. '
                . 'Return false right after %1$s().',
            $method,
            $hook
        );
    }
}
