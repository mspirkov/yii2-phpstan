<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int<1, max>|null $author_id
 * @property string $title
 * @property 'draft'|'published' $status
 * @property bool $is_pinned
 * @property int|string $external_id
 * @property int $declared
 */
final class Post extends ActiveRecord
{
    public int $declared = 0;
}
