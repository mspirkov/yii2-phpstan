<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Post>
 */
final class PostQuery extends ActiveQuery
{
    public function published(): self
    {
        return $this->andWhere(['status' => 'published']);
    }
}
