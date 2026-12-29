<?php

declare(strict_types=1);

namespace app\querymethods;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\AbstractOrderReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\ArchivedOrderReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\Customer;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\LabeledOrder;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\ModelReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\Order;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\OrderReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\ScopedOrder;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\ShadowingOrderReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\UnclearOrderReader;
use Yii;

use function PHPStan\Testing\assertType;

function plainQueries(OrderReader $reader, ArchivedOrderReader $archivedReader): void
{
    assertType('array{id: int, title: string}|null', $reader->returned()->asArray()->one());
    assertType('array{id: int, title: string}|null', OrderReader::createStatic()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->fromVariable()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->fromBranches(true)->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->fromReturns(true)->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->fromThis()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->fromSelf()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->fromStatic()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->fromOtherClass()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->overridden()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->created()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->hiddenQueryClass()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader::createStatic()->asArray()->one());
    assertType('array{id: int, title: string}|null', $archivedReader->overridden()->asArray()->one());
    assertType('array{id: int, title: string}|null', $archivedReader->returned()->asArray()->one());
    assertType('int|false', $reader->returned()->select('id')->scalar());
    assertType('int<0, max>', $reader->returned()->count());
    assertType('array<array{id: int}>', $reader->returned()->select('id')->asArray()->all());
    assertType('int|false|null', $reader->returned()->select('id')->emulateExecution()->scalar());
}

function indexedQueries(OrderReader $reader): void
{
    assertType('list<int>', $reader->returned()->select('id')->column());
    assertType('array<int, string>', $reader->returned()->select('title')->indexBy('id')->column());
    assertType('array<int>', $reader->indexed()->select('id')->column());
    assertType('array<int>', $reader->fromIndexedReturns(true)->select('id')->column());
    assertType('list<int>', $reader->indexed()->select('id')->indexBy(null)->column());
    assertType('int|false', $reader->indexed()->select('id')->scalar());
}

function modelMethods(ScopedOrder $order): void
{
    assertType('array{id: int, title: string}|null', ScopedOrder::findNew()->asArray()->one());
    assertType('array{id: int, title: string, hidden: mixed, ...<string, mixed>}|null', ScopedOrder::find()->with('hidden')->asArray()->one());

    // The object may be of a subclass with other columns
    assertType('array{id: int, title: string, ...<string, mixed>}|null', $order->findSiblings()->asArray()->one());
    assertType('array{id: int, title: string, ...<string, mixed>}|null', $order::find()->asArray()->one());
    assertType('array{id: int, title: string, ...<string, mixed>}|null', $order::findNew()->asArray()->one());
    assertType('array{id: int, name: string}|null', $order->findCustomers()->asArray()->one());
}

/**
 * The order of the calls matters: the type arguments of the first reader must not affect the others.
 *
 * @param ModelReader<Order> $orderReader
 * @param ModelReader<LabeledOrder> $labeledOrderReader
 * @param ModelReader<Customer> $customerReader
 */
function genericReaders(ModelReader $orderReader, ModelReader $labeledOrderReader, ModelReader $customerReader): void
{
    assertType('array{id: int, title: string}|null', $orderReader->found()->asArray()->one());
    assertType('array<string, mixed>|null', $labeledOrderReader->found()->asArray()->one());
    assertType('array{id: int, name: string}|null', $customerReader->found()->asArray()->one());
    assertType('array{id: int, title: string}|null', $orderReader->created()->asArray()->one());
    assertType('array{id: int, name: string}|null', $customerReader->created()->asArray()->one());
}

function privateMembers(ShadowingOrderReader $reader): void
{
    assertType('array<string, mixed>|null', $reader->fromPrivateMethod()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->fromPrivateProperty()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->own()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader->ownProperty()->asArray()->one());
}

/**
 * @param OrderReader|ArchivedOrderReader|Order $union
 */
function unclearQueries(UnclearOrderReader $reader, AbstractOrderReader $abstractReader, $union): void
{
    assertType('array<string, mixed>|null', $reader->selecting()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->selectingOrder()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->otherModel()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->severalModels(true)->asArray()->one());
    assertType('array<string, mixed>|null', $reader->severalModelReturns(true)->asArray()->one());
    assertType('array<string, mixed>|null', $reader->selectingVariable()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->selectingBranch(true)->asArray()->one());
    assertType('array<string, mixed>|null', $reader->parameter(Order::find())->asArray()->one());
    assertType('array<string, mixed>|null', $reader->passedVariable()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->capturedVariable()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->capturedByArrowFunction()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->aliasedVariable()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->variableProperty()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->variableVariable('returned')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->returnedVariableVariable('returned')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->undefinedVariable()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->recursive()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->missingMethod()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->dynamicMethod('returned')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->dynamicStaticMethod('returned')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->missingParent()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->missingClass()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->missingQueryClass()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->customQueryClass()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->configuredQuery()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->unpackedArguments([Order::class, ['select' => 'id']])->asArray()->one());
    assertType('array<string, mixed>|null', $reader->unpackedCreateObjectParams([Order::class, ['select' => 'id']])->asArray()->one());
    assertType('array<string, mixed>|null', $reader->unpackedCreateObjectArguments([Order::class])->asArray()->one());
    assertType('array<string, mixed>|null', $reader->hiddenOverride()->andWhere(['id' => 1])->asArray()->one());
    assertType('array<string, mixed>|null', $reader->hiddenOverrideInBranch(true)->andWhere(['id' => 1])->asArray()->one());
    assertType('array<string, mixed>|null', $reader->hiddenRunOverride()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->dynamicClass(Order::class)->asArray()->one());
    assertType('array<string, mixed>|null', $reader->dynamicClassMethod()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->propertyOfOtherObject($reader)->asArray()->one());
    assertType('array<string, mixed>|null', $reader->missingProperty()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->untypedProperty()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->emptyReturn()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->withoutReturn()->asArray()->one());
    assertType('array<mixed>|null', $reader->untyped()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->fromTrait()->asArray()->one());
    assertType('array<string, mixed>|null', $abstractReader->create()->asArray()->one());
    assertType('int|false|null', $reader->selecting()->select('id')->scalar());
    assertType('int|false|null', $union->returned()->select('id')->scalar());
    assertType('int|false|null', $reader->{'selecting'}()->select('id')->scalar());
}

function afterOpenHandlers(OrderReader $reader): void
{
    assertType('array<array{id: int}>', $reader->returned()->select('id')->asArray()->all(Yii::$app->afterOpen));
    assertType('int|false', $reader->returned()->select('id')->scalar(Yii::$app->afterOpen));

    assertType('array<array{id: int|numeric-string}>', $reader->returned()->select('id')->asArray()->all(Yii::$app->afterOpenAttribute));
    assertType('int|numeric-string|false', $reader->returned()->select('id')->scalar(Yii::$app->afterOpenAttribute));
}
