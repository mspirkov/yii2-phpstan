<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordConditionValidation;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int|null $category_id
 * @property float $price
 * @property bool $is_active
 */
final class Product extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'product';
    }
}
