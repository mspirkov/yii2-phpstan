<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\WidgetViewExistenceValidation\widgets;

use yii\base\Widget;

abstract class BaseWidget extends Widget
{
    public function run(): string
    {
        return $this->render('missing');
    }
}
