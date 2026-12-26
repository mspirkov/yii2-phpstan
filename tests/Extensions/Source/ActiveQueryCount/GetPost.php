<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount;

use Yii;
use yii\db\ActiveRecord;
use yii\db\Connection;

class GetPost extends ActiveRecord
{
    private const DB = 'stringify';

    public static function getDb(): Connection
    {
        return Yii::$app->get(self::DB);
    }
}
