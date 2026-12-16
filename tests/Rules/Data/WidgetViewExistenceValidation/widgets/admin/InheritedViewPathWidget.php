<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\WidgetViewExistenceValidation\widgets\admin;

use MSpirkov\Yii2\PHPStan\Tests\Rules\Data\WidgetViewExistenceValidation\widgets\OverriddenViewPathWidget;

final class InheritedViewPathWidget extends OverriddenViewPathWidget
{
    public function run(): string
    {
        return $this->render('missing');
    }
}
