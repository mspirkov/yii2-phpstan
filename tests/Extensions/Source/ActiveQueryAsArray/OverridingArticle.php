<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;

final class OverridingArticle extends BasePost
{
    public function hasOne($class, $link): ActiveQuery
    {
        return parent::hasOne($class, $link)->select('id');
    }

    public function getTag(): ActiveQuery
    {
        return $this->hasOne(Tag::class, ['id' => 'id']);
    }
}
