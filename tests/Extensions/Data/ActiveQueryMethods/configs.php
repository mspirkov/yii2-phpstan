<?php

declare(strict_types=1);

namespace app\configs;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\ConfiguredQueryReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\FlaggedOrder;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\UnclearConfiguredQueryReader;

use function PHPStan\Testing\assertType;

function inheritedFind(): void
{
    assertType('array<array{title: string}>', FlaggedOrder::find()->select(['title'])->asArray()->all());
    assertType('array<array{id: int, title: string}>', FlaggedOrder::find()->indexBy('id')->asArray()->all());
    assertType('array<int, string>', FlaggedOrder::find()->select('title')->indexBy('id')->column());
    assertType('list<string>', FlaggedOrder::find()->select('title')->column());
}

function plainConfigs(ConfiguredQueryReader $reader): void
{
    assertType('array{title: string}|null', $reader->created(true)->select('title')->asArray()->one());
    assertType('array{title: string}|null', $reader->createdObject()->select('title')->asArray()->one());
    assertType('array{title: string}|null', $reader->fromReturns(true)->select('title')->asArray()->one());
    assertType('array{title: string}|null', $reader->emptyConfig()->select('title')->asArray()->one());
    assertType('array{title: string}|null', $reader->emptyObjectConfig()->select('title')->asArray()->one());
    assertType('array{title: string}|null', $reader->constantKey()->select('title')->asArray()->one());
}

function unclearConfigs(UnclearConfiguredQueryReader $reader): void
{
    assertType('array<string, mixed>|null', $reader->yiiProperty()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->mixedProperties()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->redeclaredProperty()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->redeclaredTraitProperty()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->indexProperty()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->event()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->behavior()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->setter()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->documentedProperty()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->missingProperty()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->protectedProperty()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->staticProperty()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->withoutKey()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->numericKey()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->dynamicKey('select')->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->unpackedItems([])->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->variableConfig([])->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->unpackedConfig([])->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->extraArgument()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->namedArguments()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->objectYiiProperty()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->objectVariableConfig([])->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->objectNamedParams()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->objectExtraParam()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->objectWithoutParams()->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->objectVariableParams([])->select('title')->asArray()->one());
    assertType('array<string, mixed>|null', $reader->selectingInBranch(true)->select('title')->asArray()->one());
}
