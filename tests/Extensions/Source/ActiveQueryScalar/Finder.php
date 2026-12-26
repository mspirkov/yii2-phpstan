<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar;

use yii\db\ActiveQuery;

final class Finder
{
    /**
     * @return ActiveQuery<Post>
     */
    public static function find(): ActiveQuery
    {
        return Post::find()->emulateExecution();
    }
}
