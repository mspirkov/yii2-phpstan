<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute;

use yii\db\ActiveRecord;

/**
 * @property string $id
 * @property bool $status
 */
class Article extends ActiveRecord {}
