<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\AssetFileExistenceValidation;

use yii\web\AssetBundle;

final class FrontendAsset extends AssetBundle
{
    public $basePath = '@webroot';

    public $baseUrl = '@web';

    public $css = [
        'css/site.css',
        'css/admin.css',
    ];
}
