<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\AssetFileExistenceValidationRule;

/**
 * @extends AbstractTestCase<AssetFileExistenceValidationRule>
 */
final class AssetFileExistenceValidationRuleScopedAliasesTest extends AbstractTestCase
{
    private const DIRECTORY = 'tests/Rules/Data/AssetFileExistenceValidation/scoped-aliases';

    public function testRuleResolvesAliasForCodeInItsPaths(): void
    {
        $this->analyse(
            [
                self::getDataFilePath('scoped-aliases/backend/BackendAsset'),
                self::getDataFilePath('scoped-aliases/common/CommonAsset'),
                self::getDataFilePath('scoped-aliases/frontend/FrontendAsset'),
            ],
            [
                [$this->missing('css/site.css', self::DIRECTORY . '/backend/web'), 14, $this->tip()],
                [
                    'Asset path "@webroot" uses the alias "@webroot" that cannot be resolved. Add it to the "mspirkovYii2.aliases" parameter.',
                    9,
                ],
                [$this->missing('css/admin.css', self::DIRECTORY . '/frontend/web'), 15, $this->tip()],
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
        return AssetFileExistenceValidationRule::class;
    }

    private function tip(): string
    {
        return 'The asset path is built from the "@webroot" alias set in the "mspirkovYii2.aliases" parameter. It may point to the wrong directory.';
    }

    private function missing(string $file, string $directory): string
    {
        return sprintf(
            'Asset file "%s" does not exist at "%s/%s". Check the file path or create the file.',
            $file,
            $directory,
            $file
        );
    }
}
