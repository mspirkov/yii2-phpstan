<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Comment>
 */
final class CommentQuery extends ActiveQuery
{
    public function visible(): self
    {
        return $this->andWhere(['is_visible' => true]);
    }
}
