<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQueryInterface;

final class UnknownQueryPost extends BasePost
{
    /**
     * @return ActiveQueryInterface
     */
    public static function find(): ActiveQueryInterface
    {
        return parent::find();
    }
}
