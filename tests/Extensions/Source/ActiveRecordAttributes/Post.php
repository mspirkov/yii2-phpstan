<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes;

use yii\db\ActiveQuery;

/**
 * @property string $title
 * @property-read string $created_at
 * @property int $declared
 * @property string $password
 * @property-read Article|null $article
 * @property-write string $secret
 */
class Post extends BasePost
{
    public int $declared = 0;

    public function setPassword(string $password): void {}

    /**
     * @return ActiveQuery<Article>
     */
    public function getArticle(): ActiveQuery
    {
        return $this->hasOne(Article::class, ['id' => 'article_id']);
    }
}
