<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;

final class SelectingQuery extends ActiveQuery
{
    public function init(): void
    {
        parent::init();

        $this->select('id');
    }
}
