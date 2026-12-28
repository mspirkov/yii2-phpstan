<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Trackers\Source;

use Yii;
use yii\base\Behavior;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\Connection;

class ConstantPost extends ActiveRecord
{
    public static function getDb(): Connection
    {
        return Yii::$app->get(ComponentNames::DB);
    }

    /**
     * @return ActiveQuery<self>
     */
    public static function createQuery(): ActiveQuery
    {
        return Yii::createObject(QueryNames::POST, [self::class]);
    }

    /**
     * @return ActiveQuery<self>
     */
    public static function findActive(): ActiveQuery
    {
        return self::createQuery()->andWhere(['active' => true]);
    }

    public function behaviors(): array
    {
        return [ComponentNames::TAG => Behavior::class];
    }
}
