<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ViewRenderExistenceValidation;

use yii\base\View;

final class FrontendMailer
{
    public function render(View $view): void
    {
        $view->render('//site/index');
        $view->render('//site/missing');
    }
}
