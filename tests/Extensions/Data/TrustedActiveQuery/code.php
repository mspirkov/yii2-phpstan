<?php

declare(strict_types=1);

namespace app\trustedquery;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\TrustedActiveQuery\ArchivedOrderReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\TrustedActiveQuery\Order;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\TrustedActiveQuery\OrderQueryFactoryInterface;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\TrustedActiveQuery\OrderReader;

use function PHPStan\Testing\assertType;

function trustedMethods(OrderReader $reader, ArchivedOrderReader $archivedReader, OrderQueryFactoryInterface $factory): void
{
    assertType('int|false', $reader->buildBaseQuery()->select('id')->scalar());
    assertType('int|false', $reader->BuildBaseQuery()->select('id')->where(['title' => 'a'])->scalar());
    assertType('int<0, max>', $reader->buildBaseQuery()->count());
    assertType('array{id: int, title: string}|null', $reader->buildBaseQuery()->asArray()->one());
    assertType('array<array{id: int}>', $reader->buildBaseQuery()->select('id')->asArray()->all());
    assertType('int|false', $archivedReader->buildBaseQuery()->select('id')->scalar());
    assertType('int|false', $factory->create()->select('id')->scalar());
    assertType('array{id: int, title: string}|null', OrderReader::createQuery()->asArray()->one());
    assertType('array{id: int, title: string}|null', $reader::createQuery()->asArray()->one());
    assertType('int|false|null', $reader->buildBaseQuery()->select('id')->emulateExecution()->scalar());
}

function untrustedMethods(OrderReader $reader, OrderReader|ArchivedOrderReader|Order $union): void
{
    // The method isn't listed
    assertType('int|false|null', $reader->buildUnlistedQuery()->select('id')->scalar());
    assertType('array<string, mixed>|null', $reader->buildUnlistedQuery()->asArray()->one());

    // The body of the method or `find()` of the model selects other columns
    assertType('array<string, mixed>|null', $reader->buildSelectingQuery()->asArray()->one());
    assertType('array<string, mixed>|null', $reader->buildSelectingOrderQuery()->asArray()->one());

    // The return type doesn't name the model
    assertType('array<mixed>|null', $reader->buildUntypedQuery()->asArray()->one());

    // The class or the method is unknown
    assertType('int|false|null', $union->buildBaseQuery()->select('id')->scalar());
    assertType('int|false|null', $reader->{'buildBaseQuery'}()->select('id')->scalar());
}
