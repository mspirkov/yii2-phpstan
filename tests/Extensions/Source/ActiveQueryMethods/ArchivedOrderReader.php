<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

final class ArchivedOrderReader extends OrderReader
{
    /**
     * @return ActiveQuery<Order>
     */
    public function overridden(): ActiveQuery
    {
        return parent::overridden()->andWhere(['title' => 'archived']);
    }
}
