<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\AssetFileExistenceValidationRule;

/**
 * @extends AbstractTestCase<AssetFileExistenceValidationRule>
 */
final class AssetFileExistenceValidationRuleTest extends AbstractTestCase
{
    private const DIRECTORY = 'tests/Rules/Data/AssetFileExistenceValidation';

    public function testRule(): void
    {
        $this->analyse(
            [self::getDataFilePath('code')],
            [
                [$this->missing('css/sit.css', self::DIRECTORY . '/web'), 70, $this->tip('@webroot')],
                [$this->missing('css/missing.css', self::DIRECTORY . '/web'), 71, $this->tip('@webroot')],
                [$this->missing('js/ap.js', self::DIRECTORY . '/web'), 74, $this->tip('@webroot')],
                [$this->missing('js/main.js', __DIR__ . '/Data/AssetFileExistenceValidation/asset'), 81],
                [$this->unresolved('@bower/jquery/dist', '@bower'), 86],
                [$this->missing('js/missing.js', self::DIRECTORY . '/web'), 93, $this->tip('@webroot')],
                [$this->missing('css/theme.less', self::DIRECTORY . '/web'), 98, $this->tip('@app')],
                [$this->unresolved('@npm/library/dist', '@npm'), 103],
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
        return AssetFileExistenceValidationRule::class;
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

    private function unresolved(string $path, string $alias): string
    {
        return sprintf(
            'Asset path "%s" uses the alias "%s" that cannot be resolved. Add it to the "mspirkovYii2.aliases" parameter.',
            $path,
            $alias
        );
    }

    private function tip(string $alias): string
    {
        return sprintf(
            'The asset path is built from the "%s" alias set in the "mspirkovYii2.aliases" parameter. It may point to the wrong directory.',
            $alias
        );
    }
}
