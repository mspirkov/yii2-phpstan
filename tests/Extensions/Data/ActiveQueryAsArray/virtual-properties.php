<?php

declare(strict_types=1);

namespace app\asarray\virtual;

use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\CustomAttributesPost;
use MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray\User;

use function PHPStan\Testing\assertType;

function virtualProperties(): void
{
    assertType('array{id: int, created_at: int}|null', User::find()->asArray()->one());
    assertType('array<string, mixed>|null', CustomAttributesPost::find()->asArray()->one());
    assertType('array{id: int}|null', CustomAttributesPost::find()->select('id')->asArray()->one());
}
