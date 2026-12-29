<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $title
 * @property string $content
 */
final class Document extends ActiveRecord
{
    /**
     * @return DocumentQuery<static>
     */
    public static function find(): DocumentQuery
    {
        return new DocumentQuery(static::class);
    }
}
