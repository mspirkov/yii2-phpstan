<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordAttributes;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string|null $title
 */
abstract class BasePost extends ActiveRecord {}
