<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveRecordGetAttribute;

use yii\db\BaseActiveRecord;

/**
 * @property int $number
 */
abstract class Document extends BaseActiveRecord {}
