<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount;

use Yii;
use yii\db\ActiveRecord;
use yii\db\Connection;

final class OtherPropertyPost extends ActiveRecord
{
    public static function getDb(): Connection
    {
        return Yii::$container->stringify;
    }
}
