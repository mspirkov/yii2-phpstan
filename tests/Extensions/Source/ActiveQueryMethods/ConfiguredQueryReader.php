<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use Yii;

final class ConfiguredQueryReader
{
    /**
     * @return FlaggedQuery<Order>
     */
    public function created(bool $isActive): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['is_active' => $isActive]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function createdObject(): FlaggedQuery
    {
        return Yii::createObject(FlaggedQuery::class, [Order::class, ['is_active' => false]]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function fromReturns(bool $isActive): FlaggedQuery
    {
        if ($isActive) {
            return new FlaggedQuery(Order::class, ['is_active' => true]);
        }

        return new FlaggedQuery(Order::class, ['is_active' => false]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function emptyConfig(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, []);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function emptyObjectConfig(): FlaggedQuery
    {
        return Yii::createObject(FlaggedQuery::class, [Order::class, []]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function constantKey(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, [FlaggedQuery::PROPERTY_ACTIVE => false]);
    }
}
