<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryCount;

use yii\db\ActiveQuery;

/**
 * @extends ActiveQuery<Post>
 *
 * @method positive-int count($q = '*', $db = null)
 */
final class DocCountPostQuery extends ActiveQuery {}
