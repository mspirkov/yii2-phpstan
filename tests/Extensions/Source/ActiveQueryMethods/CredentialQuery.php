<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @template T of ActiveRecord|array = ActiveRecord|array<string, mixed>
 *
 * @extends ActiveQuery<T>
 */
final class CredentialQuery extends ActiveQuery
{
    /**
     * Only the models decrypt the secrets, so they are returned instead of arrays.
     *
     * @return $this
     */
    public function asArray($value = true): self
    {
        return $this;
    }
}
