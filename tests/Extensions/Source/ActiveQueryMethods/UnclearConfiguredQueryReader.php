<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use Yii;

final class UnclearConfiguredQueryReader
{
    /**
     * @return FlaggedQuery<Order>
     */
    public function yiiProperty(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['with' => ['author']]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function mixedProperties(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['is_active' => false, 'select' => 'id']);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function redeclaredProperty(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['select' => ['id']]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function redeclaredTraitProperty(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['asArray' => false]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function indexProperty(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['indexBy' => 'id']);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function event(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['on init' => static fn() => null]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function behavior(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['as custom' => 'CustomBehavior']);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function setter(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['flag' => true]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function documentedProperty(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['documented' => true]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function missingProperty(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['missing' => true]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function protectedProperty(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['isProtected' => true]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function staticProperty(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['isShared' => true]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function withoutKey(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['is_active']);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function numericKey(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, [0 => 'is_active']);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function dynamicKey(string $name): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, [$name => false]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function unpackedItems(array $config): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['is_active' => false, ...$config]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function variableConfig(array $config): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, $config);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function unpackedConfig(array $args): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ...$args);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function extraArgument(): FlaggedQuery
    {
        return new FlaggedQuery(Order::class, ['is_active' => false], 1);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function namedArguments(): FlaggedQuery
    {
        return new FlaggedQuery(config: ['is_active' => false], modelClass: Order::class);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function objectYiiProperty(): FlaggedQuery
    {
        return Yii::createObject(FlaggedQuery::class, [Order::class, ['select' => 'id']]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function objectVariableConfig(array $config): FlaggedQuery
    {
        return Yii::createObject(FlaggedQuery::class, [Order::class, $config]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function objectNamedParams(): FlaggedQuery
    {
        return Yii::createObject(FlaggedQuery::class, ['config' => ['is_active' => false], 'modelClass' => Order::class]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function objectExtraParam(): FlaggedQuery
    {
        return Yii::createObject(FlaggedQuery::class, [Order::class, ['is_active' => false], 1]);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function objectWithoutParams(): FlaggedQuery
    {
        return Yii::createObject(FlaggedQuery::class, []);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function objectVariableParams(array $params): FlaggedQuery
    {
        return Yii::createObject(FlaggedQuery::class, $params);
    }

    /**
     * @return FlaggedQuery<Order>
     */
    public function selectingInBranch(bool $isShort): FlaggedQuery
    {
        if ($isShort) {
            return new FlaggedQuery(Order::class, ['select' => 'id']);
        }

        return new FlaggedQuery(Order::class, ['is_active' => false]);
    }
}
