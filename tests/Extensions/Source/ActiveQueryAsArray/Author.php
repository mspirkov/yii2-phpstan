<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\Connection;
use Yii;

/**
 * @property int $id
 * @property string $name
 */
final class Author extends ActiveRecord
{
    public static function getDb(): Connection
    {
        return Yii::$app->get('stringify');
    }

    public function getTag(): ActiveQuery
    {
        return $this->hasOne(Tag::class, ['id' => 'id']);
    }
}
