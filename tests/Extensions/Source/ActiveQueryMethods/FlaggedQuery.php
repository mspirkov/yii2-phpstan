<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @template T of ActiveRecord|array = ActiveRecord|array<string, mixed>
 *
 * @extends ActiveQuery<T>
 *
 * @property bool $documented
 */
class FlaggedQuery extends ActiveQuery
{
    public const PROPERTY_ACTIVE = 'is_active';

    public static bool $isShared = false;

    public $is_active = true;

    public $select;

    public $asArray;

    protected bool $isProtected = false;

    public function setFlag(bool $flag): void
    {
        $this->select($flag ? 'id' : 'title');
    }
}
