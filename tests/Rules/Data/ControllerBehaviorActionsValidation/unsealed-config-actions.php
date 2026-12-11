<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ControllerBehaviorActionsValidation;

use yii\captcha\CaptchaAction;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\ErrorAction;

final class UnsealedConfigController extends Controller
{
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
     *     error: array{class: class-string<ErrorAction>, ...},
     *     captcha: array{class: class-string<CaptchaAction>, fixedVerifyCode: string, ...},
     * }
     */
    public function actions(): array
    {
        return [
            'error' => ['class' => ErrorAction::class, 'view' => 'error'],
            'captcha' => ['class' => CaptchaAction::class, 'fixedVerifyCode' => 'test', 'minLength' => 4],
        ];
    }
}
