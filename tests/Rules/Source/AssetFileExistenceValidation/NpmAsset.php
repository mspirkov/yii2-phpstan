<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Source\AssetFileExistenceValidation;

use yii\web\AssetBundle;

class NpmAsset extends AssetBundle
{
    public $sourcePath = '@npm/library/dist';
}
