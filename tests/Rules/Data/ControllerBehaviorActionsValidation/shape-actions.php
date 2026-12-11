<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ControllerBehaviorActionsValidation;

use yii\captcha\CaptchaAction;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\ErrorAction;

final class ShapeController extends Controller
{
    public bool $captcha = false;

    public function behaviors(): array
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'error' => ['GET'],
                    'captcha' => ['GET'],
                    'missing' => ['GET'],
                ],
            ],
        ];
    }

    /**
     * @return array{
     *     error: class-string<ErrorAction>,
     *     captcha?: array{class: class-string<CaptchaAction>, fixedVerifyCode: string},
     * }
     */
    public function actions(): array
    {
        $actions = ['error' => ErrorAction::class];
        if ($this->captcha) {
            $actions['captcha'] = ['class' => CaptchaAction::class, 'fixedVerifyCode' => 'test'];
        }

        return $actions;
    }
}

final class SkippedShapeController extends Controller
{
    public function behaviors(): array
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'error' => ['GET'],
                    'other' => ['GET'],
                ],
            ],
        ];
    }

    /**
     * @return array{error: class-string<ErrorAction>, ...<string, class-string>}
     */
    public function actions(): array
    {
        return ['error' => ErrorAction::class, 'other' => ErrorAction::class];
    }
}
