<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;

final class VariablePost extends BasePost
{
    public static function find(): ActiveQuery
    {
        $query = parent::find();

        return $query;
    }
}
