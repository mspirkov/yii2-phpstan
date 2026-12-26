<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQuerySumAverage;

use yii\db\ActiveQuery;
use yii\db\Command;

/**
 * @extends ActiveQuery<Post>
 */
final class CommandPostQuery extends ActiveQuery
{
    public function createCommand($db = null): Command
    {
        return parent::createCommand($db);
    }
}
