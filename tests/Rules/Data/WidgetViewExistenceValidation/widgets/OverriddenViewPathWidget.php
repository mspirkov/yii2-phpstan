<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\WidgetViewExistenceValidation\widgets;

use yii\base\Widget;

class OverriddenViewPathWidget extends Widget
{
    public function getViewPath(): string
    {
        return __DIR__;
    }

    public function run(): string
    {
        $this->render('@app/views/layouts/missing');

        return $this->render('missing');
    }
}
