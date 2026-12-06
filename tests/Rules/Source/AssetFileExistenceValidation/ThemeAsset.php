<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Source\AssetFileExistenceValidation;

use yii\web\AssetBundle;

class ThemeAsset extends AssetBundle
{
    public $sourcePath = '@app/assets';

    public $css = ['css/theme.less'];
}
