<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;

final class DefaultWithPost extends BasePost
{
    public static function find(): ActiveQuery
    {
        return parent::find()->with('author');
    }
}
