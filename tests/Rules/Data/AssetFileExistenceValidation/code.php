<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\AssetFileExistenceValidation;

use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\AssetFileExistenceValidation\NpmAsset;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\AssetFileExistenceValidation\ThemeAsset;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\AssetFileExistenceValidation\ThemeFiles;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\AssetFileExistenceValidation\WebAsset;
use yii\web\AssetBundle;
use yii\web\View;

final class ValidWebAsset extends AssetBundle
{
    public $basePath = '@webroot';

    public $baseUrl = '@web';

    public $css = [
        'css/site.css',
        ['css/print.css', 'media' => 'print'],
        'css/site.css?v=2#top',
    ];

    public $js = [
        ['js/app.js', 'position' => View::POS_HEAD],
    ];
}

final class ValidSourceAsset extends AssetBundle
{
    private const SCRIPT = 'js/main.js';

    public $sourcePath = '@app/assets';

    public $css = ['css/theme.less'];

    public $js = [self::SCRIPT];
}

final class ValidDirectoryAsset extends AssetBundle
{
    public $sourcePath = __DIR__ . '/assets/';

    public $js = ['js/main.js'];
}

final class ValidPublishedAsset extends AssetBundle
{
    public $sourcePath = '@app/assets';

    public $basePath = '@webroot';

    public $baseUrl = '@web';

    public $css = ['css/site.css'];
}

final class ValidInheritedDirectoryAsset extends WebAsset
{
    public $js = ['js/app.js'];
}

final class InvalidWebAsset extends AssetBundle
{
    public $basePath = '@webroot';

    public $baseUrl = '@web';

    public $css = [
        'css/sit.css',
        ['css/missing.css', 'media' => 'print'],
    ];

    public $js = ['js/ap.js'];
}

final class InvalidDirectoryAsset extends AssetBundle
{
    public $sourcePath = __DIR__ . '/asset';

    public $js = ['js/main.js'];
}

final class InvalidAliasAsset extends AssetBundle
{
    public $sourcePath = '@bower/jquery/dist';

    public $js = ['jquery.js'];
}

final class InvalidInheritedDirectoryAsset extends WebAsset
{
    public $js = ['js/missing.js'];
}

final class InvalidInheritedFilesAsset extends ThemeAsset
{
    public $sourcePath = '@app/web';
}

final class InvalidInheritedAliasAsset extends NpmAsset
{
    public $js = ['library.js'];
}

final class SkippedEntriesAsset extends AssetBundle
{
    private const SCRIPTS = ['js/missing.js'];

    public $basePath = '@webroot';

    public $baseUrl = '@web';

    public $css = [
        'https://cdn.example.com/bootstrap.css',
        '//cdn.example.com/font.css',
        '/css/web-root.css',
        YII_DEBUG ? 'css/debug.css' : 'css/prod.css',
        [],
    ];

    public $js = self::SCRIPTS;
}

final class SkippedNoDirectoryAsset extends AssetBundle
{
    public $sourcePath = null;

    public $css = ['css/missing.css'];
}

final class SkippedRelativeDirectoryAsset extends AssetBundle
{
    public $basePath = 'web';

    public $css = ['css/missing.css'];
}

final class SkippedDynamicDirectoryAsset extends AssetBundle
{
    public $sourcePath = YII_DEBUG ? '@app/assets' : '@app/dist';

    public $js = ['js/missing.js'];
}

final class SkippedInheritedFilesAsset extends ThemeAsset
{
}

final class SkippedTraitFilesAsset extends AssetBundle
{
    use ThemeFiles;

    public $basePath = '@webroot';
}

final class NotAssetBundle
{
    public $basePath = '@webroot';

    public $css = ['css/missing.css'];
}

function createAnonymousBundle(): AssetBundle
{
    return new class extends AssetBundle {
        public $basePath = '@webroot';

        public $css = ['css/missing.css'];
    };
}
