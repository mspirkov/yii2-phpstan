<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQuerySumAverage;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int<1, max>|null $author_id
 * @property string $price
 * @property float|null $rating
 * @property bool $is_pinned
 */
final class Post extends ActiveRecord {}
