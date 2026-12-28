<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @template T of ActiveRecord
 */
final class ModelReader
{
    /** @var class-string<T> */
    private string $modelClass;

    /**
     * @param class-string<T> $modelClass
     */
    public function __construct(string $modelClass)
    {
        $this->modelClass = $modelClass;
    }

    /**
     * @return ActiveQuery<T>
     */
    public function found(): ActiveQuery
    {
        return $this->modelClass::find()->andWhere(['>', 'id', 0]);
    }

    /**
     * @return ActiveQuery<T>
     */
    public function created(): ActiveQuery
    {
        return new ActiveQuery($this->modelClass);
    }
}
