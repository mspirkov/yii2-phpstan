<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Data\ComponentGetBehavior;

use yii\behaviors\BlameableBehavior;
use yii\behaviors\SluggableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;

use function PHPStan\Testing\assertType;

final class Comment extends ActiveRecord
{
    public function behaviors(): array
    {
        return ArrayHelper::merge(parent::behaviors(), [
            'timestamp' => TimestampBehavior::class,
            'sluggable' => [
                'class' => SluggableBehavior::class,
                'attribute' => 'title',
                'ensureUnique' => true,
            ],
        ]);
    }

    public function publish(): void
    {
        assertType(TimestampBehavior::class . '<' . self::class . '>|null', $this->getBehavior('timestamp'));
        assertType(SluggableBehavior::class . '<' . self::class . '>|null', $this->getBehavior('sluggable'));
    }

    public function archive(): void
    {
        $this->detachBehavior('timestamp');
        $this->attachBehavior('sluggable', BlameableBehavior::class);

        assertType('null', $this->getBehavior('timestamp'));
        assertType(
            BlameableBehavior::class . '<$this(' . self::class . ')&' . self::class . '&behaviors(timestamp: null,'
            . ' sluggable: ' . BlameableBehavior::class . ')>',
            $this->getBehavior('sluggable')
        );
    }
}
