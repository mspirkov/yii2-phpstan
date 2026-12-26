<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryScalar;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Post>
 */
final class ScalarPostQuery extends ActiveQuery
{
    public function scalar($db = null): string
    {
        return (string) parent::scalar($db);
    }
}
