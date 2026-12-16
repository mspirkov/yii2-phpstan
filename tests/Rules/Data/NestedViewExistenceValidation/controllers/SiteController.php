<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\NestedViewExistenceValidation\controllers;

use yii\web\Controller;

final class SiteController extends Controller
{
    public function actionIndex(): string
    {
        return $this->render('index');
    }
}
