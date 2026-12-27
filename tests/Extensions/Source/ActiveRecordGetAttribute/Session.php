<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute;

use yii\redis\ActiveQuery;
use yii\redis\ActiveRecord;

/**
 * @property int $id
 * @property string|null $token
 * @property-read Article|null $article
 */
final class Session extends ActiveRecord
{
    public function attributes(): array
    {
        return ['id', 'token', 'article_id'];
    }

    public function getArticle(): ActiveQuery
    {
        return $this->hasOne(Article::class, ['id' => 'article_id']);
    }
}
