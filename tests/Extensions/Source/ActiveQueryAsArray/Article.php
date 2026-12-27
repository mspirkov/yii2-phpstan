<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;

/**
 * @property int $author
 */
final class Article extends BasePost
{
    private string $relatedClass = Tag::class;

    public function getAuthor(): ActiveQuery
    {
        return $this->hasOne(Author::class, ['id' => 'id']);
    }

    public function getTags(): ActiveQuery
    {
        return $this->hasMany(Tag::class, ['id' => 'id'])->via('author')->orderBy('id');
    }

    public function getTableTags(): ActiveQuery
    {
        return $this->hasMany(Tag::class, ['id' => 'tag_id'])->viaTable('article_tag', ['article_id' => 'id']);
    }

    public function getInversePosts(): ActiveQuery
    {
        return $this->hasMany(self::class, ['id' => 'id'])->inverseOf('parent');
    }

    public function getNestedPosts(): ActiveQuery
    {
        return $this->hasMany(self::class, ['id' => 'id'])->with('author');
    }

    public function getParent(): ActiveQuery
    {
        return $this->hasOne(self::class, ['id' => 'id']);
    }

    public function getUndocumented(): ActiveQuery
    {
        return $this->hasMany(UndocumentedPost::class, ['id' => 'id']);
    }

    public function getSelectedTags(): ActiveQuery
    {
        return $this->hasMany(Tag::class, ['id' => 'id'])->select('id');
    }

    public function getLatestPosts(): ActiveQuery
    {
        return $this->hasMany(CustomFindPost::class, ['id' => 'id'])->latest();
    }

    public function getCustomPosts(): ActiveQuery
    {
        return $this->hasMany(CustomFindPost::class, ['id' => 'id'])->limit(5);
    }

    public function getPopulated(): ActiveQuery
    {
        return $this->hasMany(PopulatePost::class, ['id' => 'id']);
    }

    public function getUnknown(): ActiveQuery
    {
        return $this->hasMany(UnknownQueryPost::class, ['id' => 'id']);
    }

    public function getDynamic(): ActiveQuery
    {
        return $this->hasMany($this->relatedClass, ['id' => 'id']);
    }

    public function getNoClass(): ActiveQuery
    {
        return $this->hasMany();
    }

    public function getFound(): ActiveQuery
    {
        return Tag::find();
    }

    public function getForeign(): ActiveQuery
    {
        return (new Author())->hasOne(Tag::class, ['id' => 'id']);
    }

    public function getDefaultWith(): ActiveQuery
    {
        return $this->hasOne(DefaultWithPost::class, ['id' => 'id']);
    }

    public function getOther(): ActiveQuery
    {
        return $this->getTags();
    }

    public function getConditional(): ActiveQuery
    {
        $this->trigger('relation');

        return $this->hasOne(Author::class, ['id' => 'id']);
    }
}
