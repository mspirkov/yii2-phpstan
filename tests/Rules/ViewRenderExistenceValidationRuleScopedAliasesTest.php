<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\ViewRenderExistenceValidationRule;

/**
 * @extends AbstractTestCase<ViewRenderExistenceValidationRule>
 */
final class ViewRenderExistenceValidationRuleScopedAliasesTest extends AbstractTestCase
{
    public function testRuleResolvesAliasForCodeInItsPaths(): void
    {
        $this->analyse(
            [
                self::getDataFilePath('scoped-aliases/console/ConsoleMailer'),
                self::getDataFilePath('scoped-aliases/frontend/FrontendMailer'),
            ],
            [
                [$this->unresolved('//site/index'), 11],
                [$this->unresolved('//site/missing'), 12],
                [
                    'View "//site/missing" does not exist at "tests/Rules/Data/ViewRenderExistenceValidation/scoped-aliases/frontend/views/site/missing.php". Check the view name or create the view file.',
                    12,
                    'The view path is built from the "@app" alias set in the "mspirkovYii2.aliases" parameter. It may point to the wrong directory.',
                ],
            ],
        );
    }

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [
            self::getConfigFilePath('scoped-aliases'),
        ]);
    }

    protected static function getRuleClass(): string
    {
        return ViewRenderExistenceValidationRule::class;
    }

    private function unresolved(string $view): string
    {
        return sprintf(
            'View "%s" uses the alias "@app" that cannot be resolved. Add it to the "mspirkovYii2.aliases" parameter.',
            $view
        );
    }
}
