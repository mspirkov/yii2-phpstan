<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Source\AssetFileExistenceValidation;

use yii\web\AssetBundle;

class WebAsset extends AssetBundle
{
    public $basePath = '@webroot';

    public $baseUrl = '@web';

    public $css = ['css/site.css'];
}
