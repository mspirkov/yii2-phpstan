<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use Yii;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $secret
 */
final class Credential extends ActiveRecord
{
    /**
     * @return CredentialQuery<static>
     */
    public static function find(): CredentialQuery
    {
        return new CredentialQuery(static::class);
    }

    public function afterFind(): void
    {
        parent::afterFind();

        $this->secret = (string) Yii::$app->security->decryptByKey($this->secret, 'key');
    }
}
