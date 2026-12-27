<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryAsArray;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $password
 * @property-read int $created_at
 * @property bool $rememberMe
 */
final class User extends ActiveRecord
{
    public bool $rememberMe = false;

    public function getId(): int
    {
        return $this->id;
    }

    public function setPassword(string $password): void {}
}
