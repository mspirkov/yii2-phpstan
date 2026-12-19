<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\RedirectUsageValidation;

use Yii;
use yii\base\ActionFilter;
use yii\base\Module;
use yii\web\Controller;

final class InvalidModule extends Module
{
    public bool $isGuest = false;

    public function beforeAction($action)
    {
        if ($this->isGuest) {
            Yii::$app->controller->redirect(['site/login']);
        }

        return parent::beforeAction($action);
    }
}

final class InvalidFilter extends ActionFilter
{
    public bool $isGuest = false;

    public bool $isBlocked = false;

    public function beforeAction($action)
    {
        if ($this->isGuest) {
            Yii::$app->getResponse()->redirect(['site/login']);
        }

        $controller = $action->controller;
        if ($this->isBlocked && $controller instanceof Controller) {
            $controller->goHome();
        }

        return parent::beforeAction($action);
    }
}

final class ValidFilter extends ActionFilter
{
    public bool $isGuest = false;

    public function beforeAction($action)
    {
        if ($this->isGuest) {
            Yii::$app->getResponse()->redirect(['site/login']);

            return false;
        }

        return parent::beforeAction($action);
    }
}

final class SkippedFilter extends ActionFilter
{
    public function beforeAction($action)
    {
        // The controller of `$action` is a `yii\base\Controller`, which has no redirect methods
        $action->controller->redirect(['site/login']);

        return parent::beforeAction($action);
    }

    public function afterAction($action, $result)
    {
        Yii::$app->controller->refresh();

        return $result;
    }
}
