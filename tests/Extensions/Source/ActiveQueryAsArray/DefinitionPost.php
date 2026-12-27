<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use Yii;
use yii\db\ActiveQuery;

final class DefinitionPost extends BasePost
{
    public static function find(): ActiveQuery
    {
        return Yii::createObject(['class' => CustomFindPostQuery::class, 'with' => ['author']]);
    }
}
