<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use Yii;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $rank
 * @property string $title
 */
final class Task extends ActiveRecord
{
    public const STATUS_ACTIVE = 1;

    /**
     * @return TaskQuery<static>
     */
    public static function find(): TaskQuery
    {
        return Yii::createObject(TaskQuery::class, [static::class]);
    }

    /**
     * @return DocumentQuery<Document>
     */
    public function getDocument(): DocumentQuery
    {
        return $this->hasOne(Document::class, ['id' => 'document_id']);
    }
}
