<?php

declare(strict_types=1);

namespace app\app\queries;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\AbstractRecord;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\BranchingPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\ClosurePost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\CommandPostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\CountPostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\DocCountPostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\GetPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\HolderPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\InheritedPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\NewConnectionPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\OtherPropertyPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\Post;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\PostQuery;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\PropertyPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\UnknownGetterPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount\VariablePost;
use Yii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\Connection;
use yii\db\Query;

use function PHPStan\Testing\assertType;

function models(): void
{
    assertType('int<0, max>', Post::find()->count());
    assertType('int<0, max>', Post::find()->where(['id' => 1])->count('DISTINCT id'));
    assertType('int<0, max>', Post::find()->count('*', null));
    assertType('0|numeric-string', PropertyPost::find()->count());
    assertType('0|numeric-string', GetPost::find()->count());
    assertType('0|numeric-string', InheritedPost::find()->count());
}

/**
 * @param ActiveQuery<GetPost>|ActiveQuery<PropertyPost> $sameType
 * @param ActiveQuery<GetPost>|ActiveQuery<Post> $differentTypes
 */
function unions(ActiveQuery $sameType, ActiveQuery $differentTypes): void
{
    assertType('0|numeric-string', $sameType->count());
    assertType('int<0, max>|numeric-string', $differentTypes->count());
}

function connections(): void
{
    assertType('0|numeric-string', Post::find()->count('*', Yii::$app->get('stringify')));
    assertType('0|numeric-string', Post::find()->count('*', GetPost::getDb()));
    assertType('0|numeric-string', Post::find()->count(db: Yii::$app->stringify));
    assertType('int<0, max>', GetPost::find()->count('*', Yii::$app->getDb()));
    assertType('int<0, max>', GetPost::find()->count('*', Post::getDb()));
}

/**
 * @param array{string, Connection} $args
 * @param class-string<Post> $class
 */
function unknownConnections(
    string $id,
    ?Connection $db,
    array $args,
    string $class
): void {
    assertType('int<0, max>|numeric-string', Post::find()->count('*', $db));
    assertType('int<0, max>|numeric-string', Post::find()->count(...$args));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->get($id)));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->get()));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->{$id}));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Yii::$app->getUndefined()));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', $class::getDb()));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Post::instance()));
    assertType('int<0, max>|numeric-string', Post::find()->count('*', Query::getDb()));
}

/**
 * @param ActiveQuery<ActiveRecord> $records
 * @param ActiveQuery<AbstractRecord> $abstractRecords
 */
function unknownModels(ActiveQuery $query, ActiveQuery $records, ActiveQuery $abstractRecords): void
{
    assertType('int<0, max>|numeric-string', $query->count());
    assertType('int<0, max>|numeric-string', $records->count());
    assertType('int<0, max>|numeric-string', $abstractRecords->count());
    assertType('int<0, max>|numeric-string', Post::find()->asArray()->count());
    assertType('int<0, max>|numeric-string', BranchingPost::find()->count());
    assertType('int<0, max>|numeric-string', ClosurePost::find()->count());
    assertType('int<0, max>|numeric-string', HolderPost::find()->count());
    assertType('int<0, max>|numeric-string', NewConnectionPost::find()->count());
    assertType('int<0, max>|numeric-string', OtherPropertyPost::find()->count());
    assertType('int<0, max>|numeric-string', UnknownGetterPost::find()->count());
    assertType('int<0, max>|numeric-string', VariablePost::find()->count());
}

/**
 * @param CommandPostQuery|PostQuery $union
 */
function queryClasses(
    PostQuery $query,
    CountPostQuery $countQuery,
    DocCountPostQuery $docCountQuery,
    CommandPostQuery $commandQuery,
    ActiveQuery $union
): void {
    assertType('int<0, max>', $query->published()->count());
    assertType('int', $countQuery->count());
    assertType('int<1, max>', $docCountQuery->count());
    assertType('int|string|null', $commandQuery->count());
    assertType('int|string|null', $union->count());
    assertType('int|string|null', (new Query())->count());
}
