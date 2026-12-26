<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMinMax;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int<1, max>|null $author_id
 * @property string $title
 * @property float $rating
 * @property int $declared
 */
final class Post extends ActiveRecord
{
    public int $declared = 0;
}
