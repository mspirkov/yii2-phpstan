<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Post>
 */
final class PopulatePostQuery extends ActiveQuery
{
    public function populate($rows): array
    {
        return parent::populate($rows);
    }
}
