<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\TrustedActiveQuery;

use MSpirkov\Yii2\Db\ActiveRecord\AbstractRepository;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\TrustedActiveQuery\Order;

use function PHPStan\Testing\assertType;

/**
 * @template T of Order
 *
 * @extends AbstractRepository<T>
 */
abstract class BaseRepository extends AbstractRepository
{
    public function run(): void
    {
        // A subclass of the model may have other columns
        assertType('array<string, mixed>|null', $this->find()->asArray()->one());
    }
}
