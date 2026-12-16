<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\WidgetViewExistenceValidation\widgets;

use yii\base\Widget;

class MenuWidget extends Widget
{
    private const EXISTING = 'menu';

    public function renderValid(): void
    {
        $this->render('menu');
        $this->render('menu.php');
        $this->render(self::EXISTING);
        $this->render('sub/item');
        $this->render('@app/views/layouts/main');
        $this->render('//layouts/main');
    }

    public function renderInvalid(MenuWidget $widget): void
    {
        $this->render('missing');
        $this->render('missing.php');
        $this->render('sub/missing');
        $this->render('@app/views/layouts/missing');
        $this->render('//layouts/missing');
        $this->render('@unknown/missing');
        $this->RENDER('missing');
        $widget->render('missing');

        $view = 'missing';
        $this->render($view);
    }
}
