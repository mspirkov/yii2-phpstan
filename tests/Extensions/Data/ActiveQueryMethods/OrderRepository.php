<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ActiveQueryMethods;

use MSpirkov\Yii2\Db\ActiveRecord\AbstractRepository;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\Order;

use function PHPStan\Testing\assertType;

/**
 * @extends AbstractRepository<Order>
 */
class OrderRepository extends AbstractRepository
{
    public function __construct()
    {
        parent::__construct(Order::class);
    }

    public function run(): void
    {
        assertType('int|false', $this->find()->select('id')->where(['title' => 'a'])->scalar());
        assertType('int<0, max>', $this->find()->count());
        assertType('array{id: int, title: string}|null', $this->find()->asArray()->one());
        assertType('array{id: int, title: string}|null', parent::find()->asArray()->one());
        assertType(Order::class . '|null', $this->find()->one());
    }
}
