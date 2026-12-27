<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute;

use MongoDB\BSON\ObjectId;
use yii\mongodb\ActiveQuery;
use yii\mongodb\ActiveRecord;

/**
 * @property ObjectId $_id
 * @property array<string, mixed> $context
 * @property-read Article|null $article
 */
final class LogEntry extends ActiveRecord
{
    public function attributes(): array
    {
        return ['_id', 'context', 'article_id'];
    }

    public function getArticle(): ActiveQuery
    {
        return $this->hasOne(Article::class, ['id' => 'article_id']);
    }
}
