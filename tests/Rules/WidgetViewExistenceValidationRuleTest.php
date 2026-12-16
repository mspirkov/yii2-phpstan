<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\WidgetViewExistenceValidationRule;

/**
 * @extends AbstractTestCase<WidgetViewExistenceValidationRule>
 */
final class WidgetViewExistenceValidationRuleTest extends AbstractTestCase
{
    private const TIP = 'The view path is built from the "@app" alias set in the "mspirkovYii2.aliases" parameter. It may point to the wrong directory.';

    public function testRule(): void
    {
        $this->analyse(
            [
                self::getDataFilePath('widgets/MenuWidget'),
                self::getDataFilePath('widgets/SkippedWidget'),
                self::getDataFilePath('widgets/BaseWidget'),
            ],
            [
                [$this->message('missing', 'widgets/views/missing'), 23],
                [$this->message('missing.php', 'widgets/views/missing'), 24],
                [$this->message('sub/missing', 'widgets/views/sub/missing'), 25],
                [$this->message('@app/views/layouts/missing', 'views/layouts/missing', true), 26, self::TIP],
                [$this->message('//layouts/missing', 'views/layouts/missing', true), 27, self::TIP],
                [$this->unresolved('@unknown/missing', '@unknown'), 28],
                [$this->message('missing', 'widgets/views/missing'), 29],
                [$this->message('missing', 'widgets/views/missing'), 30],
                [$this->message('missing', 'widgets/views/missing'), 33],
            ],
        );
    }

    public function testRuleResolvesViewsNextToTheWidgetClass(): void
    {
        $this->analyse(
            [
                self::getDataFilePath('widgets/admin/AdminMenuWidget'),
                self::getDataFilePath('NoViews/EmptyWidget'),
            ],
            [
                [$this->message('index', 'NoViews/views/index'), 11],
                [$this->message('menu', 'widgets/admin/views/menu'), 13],
            ],
        );
    }

    public function testRuleSkipsRelativeViewsOfWidgetsWithOverriddenViewPath(): void
    {
        $this->analyse(
            [
                self::getDataFilePath('widgets/OverriddenViewPathWidget'),
                self::getDataFilePath('widgets/admin/InheritedViewPathWidget'),
            ],
            [
                [$this->message('@app/views/layouts/missing', 'views/layouts/missing', true), 16, self::TIP],
            ],
        );
    }

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [
            self::getConfigFilePath('config'),
        ]);
    }

    protected static function getRuleClass(): string
    {
        return WidgetViewExistenceValidationRule::class;
    }

    /**
     * @param bool $relative whether the path is built from an alias, which the test config sets relative to the project root
     */
    private function message(string $view, string $file, bool $relative = false): string
    {
        $path = $relative
            ? 'tests/Rules/Data/WidgetViewExistenceValidation/' . $file . '.php'
            : self::getDataFilePath($file);

        return sprintf('View "%s" does not exist at "%s". Check the view name or create the view file.', $view, $path);
    }

    private function unresolved(string $view, string $alias): string
    {
        return sprintf(
            'View "%s" uses the alias "%s" that cannot be resolved. Add it to the "mspirkovYii2.aliases" parameter.',
            $view,
            $alias
        );
    }
}
