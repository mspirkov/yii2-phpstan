<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ComponentGetBehavior;

use stdClass;
use yii\behaviors\AttributeBehavior;
use yii\behaviors\AttributeTypecastBehavior;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\SluggableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

class Post extends ActiveRecord
{
    public const SLUG_BEHAVIOR = 'slug';

    public string $behaviorClass = TimestampBehavior::class;

    public function behaviors(): array
    {
        return [
            'timestamp' => TimestampBehavior::class,
            'blameable' => ['class' => BlameableBehavior::class, 'createdByAttribute' => 'author_id'],
            'typecast' => ['__class' => AttributeTypecastBehavior::class, 'class' => AttributeBehavior::class],
            self::SLUG_BEHAVIOR => [
                'class' => SluggableBehavior::class,
                'value' => function (): string {
                    return 'slug';
                },
            ],
            'object' => new AttributeBehavior(),
            'notBehavior' => stdClass::class,
            'dynamic' => ['class' => $this->behaviorClass],
            'attribute' => [
                'class' => AttributeBehavior::class,
                ...(YII_DEBUG ? ['preserveNonEmptyValues' => true] : []),
            ],
            AttributeBehavior::class,
        ];
    }
}
