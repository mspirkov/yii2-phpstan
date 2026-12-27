<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveQuery;

final class InitPostQuery extends ActiveQuery
{
    public function init(): void
    {
        parent::init();

        $this->with('author');
    }
}
