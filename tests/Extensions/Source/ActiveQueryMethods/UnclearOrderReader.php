<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use LogicException;
use Yii;
use yii\db\ActiveQuery;

final class UnclearOrderReader
{
    use OrderQueryTrait;

    /** @var class-string<Order> */
    private string $modelClass = Order::class;

    private string $untypedClass = Order::class;

    /**
     * @return ActiveQuery<Order>
     */
    public function selecting(): ActiveQuery
    {
        return Order::find()->select('id');
    }

    /**
     * @return ActiveQuery<SelectingOrder>
     */
    public function selectingOrder(): ActiveQuery
    {
        return SelectingOrder::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function otherModel(): ActiveQuery
    {
        return Customer::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function severalModels(bool $isNew): ActiveQuery
    {
        return $isNew ? Order::find() : Customer::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function severalModelReturns(bool $isNew): ActiveQuery
    {
        if ($isNew) {
            return Order::find();
        }

        return Customer::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function selectingVariable(): ActiveQuery
    {
        $query = Order::find();
        $query->select('id');

        return $query;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function selectingBranch(bool $isShort): ActiveQuery
    {
        if ($isShort) {
            return Order::find()->select('id');
        }

        return Order::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function parameter(ActiveQuery $query): ActiveQuery
    {
        return $query->andWhere(['>', 'id', 0]);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function passedVariable(): ActiveQuery
    {
        $query = Order::find();
        $this->customize($query);

        return $query;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function capturedVariable(): ActiveQuery
    {
        $query = Order::find();
        $customize = static function () use ($query): void {
            $query->select('id');
        };

        $customize();

        return $query;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function capturedByArrowFunction(): ActiveQuery
    {
        $query = Order::find();
        $customize = static fn(): ActiveQuery => $query->select('id');
        $customize();

        return $query;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function aliasedVariable(): ActiveQuery
    {
        $query = Order::find();
        $alias = $query;
        $alias->select('id');

        return $query;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function variableProperty(): ActiveQuery
    {
        $query = Order::find();
        $query->select = ['id'];

        return $query;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function variableVariable(string $name): ActiveQuery
    {
        $query = Order::find();
        $$name->select('id');

        return $query;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function returnedVariableVariable(string $name): ActiveQuery
    {
        return $$name;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function undefinedVariable(): ActiveQuery
    {
        return $query;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function recursive(): ActiveQuery
    {
        return $this->recursive();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function missingMethod(): ActiveQuery
    {
        return $this->missing();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function dynamicMethod(string $name): ActiveQuery
    {
        return $this->$name();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function dynamicStaticMethod(string $name): ActiveQuery
    {
        return static::$name();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function missingParent(): ActiveQuery
    {
        return parent::missingParent();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function missingClass(): ActiveQuery
    {
        return Missing::create();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function missingQueryClass(): ActiveQuery
    {
        return new MissingQuery(Order::class);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function customQueryClass(): ActiveQuery
    {
        return new SelectingQuery(Order::class);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function configuredQuery(): ActiveQuery
    {
        return new ActiveQuery(Order::class, ['select' => 'id']);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function unpackedArguments(array $args): ActiveQuery
    {
        return new ActiveQuery(...$args);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function unpackedCreateObjectParams(array $args): ActiveQuery
    {
        return Yii::createObject(ActiveQuery::class, [...$args]);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function unpackedCreateObjectArguments(array $args): ActiveQuery
    {
        return Yii::createObject(ActiveQuery::class, ...[$args]);
    }

    /**
     * @return ActiveQuery<LabeledOrder>
     */
    public function hiddenOverride(): ActiveQuery
    {
        return LabeledOrder::find();
    }

    /**
     * @return ActiveQuery<LabeledOrder>
     */
    public function hiddenOverrideInBranch(bool $isNew): ActiveQuery
    {
        if ($isNew) {
            return new ActiveQuery(LabeledOrder::class);
        }

        return LabeledOrder::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function hiddenRunOverride(): ActiveQuery
    {
        return new NarrowingOneQuery(Order::class);
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function dynamicClass(string $class): ActiveQuery
    {
        return $class::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function dynamicClassMethod(): ActiveQuery
    {
        return $this->modelClass::findSelecting();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function propertyOfOtherObject(self $reader): ActiveQuery
    {
        return $reader->modelClass::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function missingProperty(): ActiveQuery
    {
        return $this->missingClass::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function untypedProperty(): ActiveQuery
    {
        return $this->untypedClass::find();
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function emptyReturn(): ActiveQuery
    {
        return;
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function withoutReturn(): ActiveQuery
    {
        throw new LogicException();
    }

    public function untyped(): ActiveQuery
    {
        return Order::find();
    }

    private function customize(ActiveQuery $query): void
    {
        $query->select('id');
    }
}
