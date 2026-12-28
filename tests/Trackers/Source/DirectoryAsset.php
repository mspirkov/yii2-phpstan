<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Trackers\Source;

use yii\web\AssetBundle;

class DirectoryAsset extends AssetBundle
{
    public $sourcePath = __DIR__ . '/..';
}
