<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;

/**
 * @property string|null $title
 * @property bool $is_pinned
 * @property string $status
 * @property Post $parent
 * @property string $slug
 * @property int $declared
 * @property-read string $summary
 * @property-write string $password
 */
final class Post extends BasePost
{
    public int $declared = 0;

    public function getSummary(): string
    {
        return 'summary';
    }

    public function getStatus(): string
    {
        return 'status';
    }

    /**
     * @return ActiveQuery<Post>
     */
    public function getParent(): ActiveQuery
    {
        return $this->hasOne(self::class, ['id' => 'id']);
    }

    public function getSlug(): string
    {
        return 'slug';
    }

    public function setSlug(string $slug): void {}
}
