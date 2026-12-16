<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\WidgetViewExistenceValidation\NoViews;

use yii\base\Widget;

final class EmptyWidget extends Widget
{
    public function run(): string
    {
        return $this->render('index');
    }
}
