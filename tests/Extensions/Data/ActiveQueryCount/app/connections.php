<?php

declare(strict_types=1);

namespace app\app\connections;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\Post;
use Yii;

use function PHPStan\Testing\assertType;

function native(): void
{
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->db));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->mysqlAttribute));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->pgsql));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->reconnecting));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->slaves));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->masters));
}

function strings(): void
{
    assertType('numeric-string', Post::find()->count('*', Yii::$app->stringify));
    assertType('numeric-string', Post::find()->count('*', Yii::$app->sqlite));
    assertType('numeric-string', Post::find()->count('*', Yii::$app->disabledSlaves));
}

function emulatedPrepares(): void
{
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->mysql));

    if (PHP_VERSION_ID >= 80100) {
        assertType('int<0, max>', Post::find()->count('*', Yii::$app->mysql));
        assertType('int<0, max>', Post::find()->count('*', Yii::$app->mysqlOverriddenAttribute));
    } else {
        assertType('numeric-string', Post::find()->count('*', Yii::$app->mysql));
        assertType('numeric-string', Post::find()->count('*', Yii::$app->mysqlOverriddenAttribute));
    }
}

function unknown(): void
{
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->mixedSlaves));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->mixedMasters));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->invalidSlave));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->sqlsrv));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->withoutDsn));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->otherDriver));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->constructorConfig));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->sharedPdo));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->customPdoClass));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->initializing));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->configuring));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->emulating));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->undefinedClass));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->undefined));
}

function containerNative(): void
{
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->definition));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->definitionAlias));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->definitionInstance));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->definitionEmptyParams));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->masterDefinition));
}

function containerStrings(): void
{
    assertType('numeric-string', Post::find()->count('*', Yii::$app->container));
    assertType('numeric-string', Post::find()->count('*', Yii::$app->definitionOverridden));
}

function containerUnknown(): void
{
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->definitionParams));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->definitionCycle));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->definitionObject));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->definitionCallable));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->definitionWithoutClass));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->definitionSlave));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->definitionMasters));
}

function closureNative(): void
{
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->closure));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->closureSingleton));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->closurePassedConfig));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->closureMerged));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->closureSpread));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->closureClassName));
}

function closureStrings(): void
{
    assertType('numeric-string', Post::find()->count('*', Yii::$app->closureIgnoredConfig));
    assertType('numeric-string', Post::find()->count('*', Yii::$app->closureUnknownPassword));
    assertType('numeric-string', Post::find()->count('*', Yii::$app->closureArrayHelper));
}

function closureUnknown(): void
{
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureVariadicConfig));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureWithoutConfig));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownConfig));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnpackedConfig));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureExtraArgument));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownClass));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownVariable));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownDsn));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownPart));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownKey));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownSpread));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownMerge));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownArgument));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureInvalidMerge));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUndefinedHelper));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownAttribute));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownAttributes));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureUnknownVariablePart));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureBranching));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureItemAssignment));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureFactory));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureWithoutReturn));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureInternal));
}

function afterOpenNative(): void
{
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->afterOpenCommand));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->afterOpenSlave));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->afterOpenMaster));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->afterOpenDefinition));
    assertType('int<0, max>', Post::find()->count('*', Yii::$app->closureAfterOpen));
}

function afterOpenStrings(): void
{
    assertType('numeric-string', Post::find()->count('*', Yii::$app->afterOpenStrings));
}

function afterOpenUnknown(): void
{
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->afterOpenAttribute));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->afterOpenSlaveAttribute));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->afterOpenMasterAttribute));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->afterOpenDefinitionAttribute));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->closureAfterOpenAttribute));
}
