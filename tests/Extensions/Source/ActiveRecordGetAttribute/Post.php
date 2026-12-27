<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute;

use yii\db\ActiveQuery;

/**
 * @property string $title
 * @property int<1, max>|null $author_id
 * @property 'draft'|'published' $status
 * @property string $slug
 * @property int $declared
 * @property string $password
 * @property-read string $created_at
 * @property-read int $commentCount
 * @property-read Article|null $article
 * @property-write string $secret
 *
 * @mixin CounterBehavior
 */
final class Post extends BasePost
{
    public int $declared = 0;

    public function getSlug(): string
    {
        return '';
    }

    public function setPassword(string $password): void {}

    public function getCommentCount(): int
    {
        return 0;
    }

    /**
     * @return ActiveQuery<Article>
     */
    public function getArticle(): ActiveQuery
    {
        return $this->hasOne(Article::class, ['id' => 'article_id']);
    }
}
