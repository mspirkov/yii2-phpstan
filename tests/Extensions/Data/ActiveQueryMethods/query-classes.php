<?php

declare(strict_types=1);

namespace app\queryclasses;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\Comment;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\Credential;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\Document;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\HiddenTask;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\NarrowedTask;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\ScalarTask;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\Task;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\TaskReader;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods\UnclearTask;

use function PHPStan\Testing\assertType;

function positions(): void
{
    assertType('array<array{id: int, rank: int}>', Task::find()->active()->select(['id', 'rank'])->asArray()->all());
    assertType('array<array{id: int, rank: int}>', Task::find()->select(['id', 'rank'])->active()->asArray()->all());
    assertType('array<array{id: int, rank: int}>', Task::find()->select(['id', 'rank'])->asArray()->active()->all());
    assertType('array<array{id: int}>', Task::find()->active()->select('id')->latest()->asArray()->filtered('a')->all());
    assertType('array{id: int, rank: int, title: string}|null', Task::find()->active()->asArray()->one());
}

function bodies(): void
{
    assertType('array{id: int}|null', Task::find()->latest()->select('id')->asArray()->one());
    assertType('array{id: int}|null', Task::find()->filtered('a', true)->select('id')->asArray()->one());
    assertType('array{id: int}|null', Task::find()->qualified()->select('id')->asArray()->one());
    assertType('array{id: int}|null', Task::find()->extended()->select('id')->asArray()->one());
    assertType('array{id: int}|null', Task::find()->inherited()->select('id')->asArray()->one());
    assertType('array{id: int}|null', Task::find()->abstractScope()->select('id')->asArray()->one());
    assertType('array{id: int}|null', Task::find()->orWhere(['id' => 1])->select('id')->asArray()->one());
    assertType('array{id: int}|null', Task::find()->orFilterWhere(['id' => 1])->select('id')->asArray()->one());
    assertType('array{id: int}|null', Task::find()->withAuthorTable()->select('id')->asArray()->one());
    assertType('array{id: int}|null', Task::find()->callingMissingClass()->select('id')->asArray()->one());
    assertType('array{id: int}|null', UnclearTask::find()->active()->select('id')->asArray()->one());
}

function runs(): void
{
    foreach (Task::find()->active()->select('id')->asArray()->each() as $row) {
        assertType('array{id: int}', $row);
    }

    foreach (Task::find()->active()->select('id')->asArray()->batch() as $rows) {
        assertType('array<array{id: int}>', $rows);
    }

    assertType('array{id: int}|null', Task::find()->active()->select('id')->asArray()->one());
    assertType('list<int>', Task::find()->active()->select('id')->column());
    assertType('list<int>', Task::find()->select('id')->active()->column());
    assertType('int|false', Task::find()->active()->select('id')->scalar());
    assertType('int|false', Task::find()->select('id')->active()->scalar());
    assertType('int<0, max>', Task::find()->active()->count());
    assertType('int|null', Task::find()->active()->min('id'));
    assertType('int|null', Task::find()->active()->max('id'));
    assertType('int|numeric-string|null', Task::find()->active()->sum('rank'));
    assertType('numeric-string|null', Task::find()->active()->average('rank'));
    assertType(Task::class . '|null', Task::find()->active()->one());
}

function otherQueryClasses(TaskReader $reader): void
{
    assertType('array{id: int}|null', Comment::find()->visible()->select('id')->asArray()->one());
    assertType('array{id: int}|null', Comment::find()->select('id')->asArray()->visible()->one());
    assertType('int|false', Comment::find()->visible()->select('id')->scalar());
    assertType('array{id: int}|null', $reader->active()->select('id')->asArray()->one());
    assertType('array{id: int}|null', $reader->activeVariable()->select('id')->asArray()->one());
    assertType('array{id: int}|null', $reader->active()->active()->select('id')->asArray()->one());
    assertType('array<int>', $reader->indexed()->select('id')->column());
    assertType('array<string, mixed>|null', $reader->selecting()->asArray()->one());
}

function hiddenClasses(): void
{
    // The class of the query, which the type doesn't name, overrides the method in a plain way
    assertType('array{id: int}|null', HiddenTask::find()->orWhere(['id' => 1])->select('id')->asArray()->one());
    assertType('list<int>', HiddenTask::find()->orWhere(['id' => 1])->select('id')->column());

    // The method declares `ActiveQuery`, but the query still has the methods that its class overrides
    assertType('array{id: int}|null', Task::find()->untypedScope()->select('id')->asArray()->one());
    assertType('int|false', Task::find()->select('id')->untypedScope()->orWhere(['id' => 1])->scalar());
    assertType('array<string, mixed>|null', NarrowedTask::find()->hiding()->andWhere(['id' => 1])->asArray()->one());
    assertType('int|string|false|null', NarrowedTask::find()->select('id')->hiding()->andWhere(['id' => 1])->scalar());

    // Unlike `ActiveQuery` in the type, the class of the query overrides `scalar()`
    assertType('int|string|false|null', ScalarTask::find()->select('id')->hiding()->scalar());
}

function indexes(): void
{
    assertType('array<int>', Task::find()->indexed()->select('id')->column());
    assertType('array<int>', Task::find()->select('id')->indexedInside()->column());
    assertType('array<int>', Task::find()->indexBy('id')->indexed()->select('id')->column());
    assertType('array<int, int>', Task::find()->indexed()->indexBy('id')->select('id')->column());
    assertType('array<int, string>', Task::find()->indexBy('id')->active()->select('title')->column());
    assertType('list<int>', Task::find()->indexed()->indexBy(null)->select('id')->column());
    assertType('array<array{id: int}>', Task::find()->indexed()->select('id')->asArray()->all());
}

function groupsAndJoins(): void
{
    // The calls inside the method don't tell whether the rows are surely grouped
    assertType('array<array{x: int|null}>', Task::find()->grouped()->select(['x' => 'MAX(id)'])->asArray()->all());
    assertType('array<array{x: int}>', Task::find()->grouped()->groupBy('id')->select(['x' => 'MAX(id)'])->asArray()->all());
    assertType('array<array{x: int}>', Task::find()->groupBy('id')->grouped()->select(['x' => 'MAX(id)'])->asArray()->all());
    assertType('array<array{id: int}>', Task::find()->grouped()->select('id')->asArray()->all());
    assertType('array{id: int|null}|null', Task::find()->active()->rightJoin('author')->select('id')->asArray()->one());
    assertType('int|false|null', Task::find()->active()->emulateExecution()->select('id')->scalar());
}

function unclearMethods(): void
{
    // Without the methods of the query class the rows are known
    assertType('array{id: int, rank: int}|null', UnclearTask::find()->asArray()->one());

    assertType('array<string, mixed>|null', UnclearTask::find()->selecting()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->addSelecting()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->loading()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->joining()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->withoutArrays()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->emulating()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->running()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->selectingStatement()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->writingProperty()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->readingProperty()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->passing()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->aliasing()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->aliasingResult()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->capturing()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->capturingByArrowFunction()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->capturingParent()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->dynamicCall('select')->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->dynamicReturn('select')->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->dynamicVariable('select')->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->dynamicStaticCall('x')->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->dynamicParentCall('select')->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->callingYiiClass()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->callingSubclass()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->callingMissing()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->including('x.php')->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->cloning()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->creating()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->finding()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->ternary(true)->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->partly(true)->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->callingUnclear()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->callingUnclearParent()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->abstractScope()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->mutual()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->mutualBack()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->groupedWithTotals()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->groupedByUnknown('id')->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->groupedByUnpacked(['id'])->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->groupedByNothing()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->groupedByArguments(['id'])->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->withoutReturn()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->filteredHaving()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->fromTrait()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->documented()->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->having(['>', 'rank', 0])->asArray()->one());
    assertType('array<string, mixed>|null', UnclearTask::find()->filterHaving(['>', 'rank', 0])->asArray()->one());
}

function unclearMethodsInOtherPositions(): void
{
    assertType('array<string, mixed>|null', UnclearTask::find()->asArray()->withoutArrays()->one());
    assertType('int|false|null', UnclearTask::find()->emulating()->select('id')->scalar());
    assertType('int|string|false|null', UnclearTask::find()->select('rank')->selecting()->scalar());
    assertType('array', UnclearTask::find()->select('rank')->selecting()->column());
}

function overriddenYiiMethods(): void
{
    // `asArray()` of the query class keeps returning models, which decrypt the secrets
    assertType(Credential::class . '|null', Credential::find()->asArray()->one());

    // `prepare()` of the query class leaves out a column after all the calls in the chain
    assertType('array<string, mixed>|null', Document::find()->asArray()->one());
    assertType('array<string, mixed>|null', Document::find()->published()->asArray()->one());
    assertType('int|string|false|null', Document::find()->published()->select('id')->scalar());
    assertType('array', Document::find()->published()->select('id')->column());
    assertType(
        'array{id: int, document: mixed, ...<string, mixed>}|null',
        Task::find()->select('id')->with('document')->asArray()->one()
    );
}
