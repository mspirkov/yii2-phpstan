<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\WidgetViewExistenceValidation\widgets\admin;

use MSpirkov\Yii2\PHPStan\Tests\Rules\Data\WidgetViewExistenceValidation\widgets\MenuWidget;

final class AdminMenuWidget extends MenuWidget
{
    public function run(): string
    {
        $this->render('admin-menu');

        return $this->render('menu');
    }
}
