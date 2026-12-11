<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ControllerBehaviorActionsValidation;

use yii\filters\VerbFilter;
use yii\rest\ActiveController;

final class PostController extends ActiveController
{
    public $modelClass = 'app\models\Post';

    public function behaviors(): array
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'index' => ['GET'],
                    'delete' => ['DELETE'],
                    'missing' => ['GET'],
                ],
            ],
        ];
    }
}
