<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\RedirectUsageValidation;

use Yii;
use yii\base\Action;
use yii\web\Controller;

/**
 * @extends Action<Controller>
 */
final class InvalidAction extends Action
{
    public function beforeRun()
    {
        if (Yii::$app->getUser()->getIsGuest()) {
            $this->controller->goHome();
        }

        return parent::beforeRun();
    }

    public function run()
    {
        $this->controller->redirect(['index']);

        return $this->controller->render('view');
    }
}

// Without `@extends`, the redirect can still go through the controller of the application or the response
final class InvalidPlainAction extends Action
{
    public function beforeRun()
    {
        if (Yii::$app->getUser()->getIsGuest()) {
            Yii::$app->controller->goHome();
        }

        return parent::beforeRun();
    }

    public function run()
    {
        Yii::$app->response->redirect(['index']);

        return 'done';
    }
}

/**
 * @extends Action<Controller>
 */
final class ValidAction extends Action
{
    public function beforeRun()
    {
        if (Yii::$app->getUser()->getIsGuest()) {
            $this->controller->redirect(['site/login']);

            return false;
        }

        return parent::beforeRun();
    }

    public function run()
    {
        $this->controller->refresh();
    }
}

/**
 * @extends Action<Controller>
 */
final class SkippedAction extends Action
{
    public function run()
    {
        $this->redirect(['index']);

        return 'done';
    }

    public function redirectHome()
    {
        $this->controller->goHome();

        return 'done';
    }
}

// Without `@extends`, the controller is a `yii\base\Controller`, which has no redirect methods
final class SkippedBaseControllerAction extends Action
{
    public function run()
    {
        $this->controller->redirect(['index']);

        return 'done';
    }
}
