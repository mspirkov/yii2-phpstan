<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\WidgetViewExistenceValidation\widgets;

use yii\base\View;
use yii\base\Widget;
use yii\widgets\ActiveField;

final class SkippedWidget extends Widget
{
    /**
     * @param MenuWidget|OverriddenViewPathWidget $unionWidget
     */
    public function renderSkipped(
        string $dynamic,
        array $args,
        View $view,
        ActiveField $field,
        Widget $baseWidget,
        $unionWidget
    ): void {
        $this->render($dynamic);
        $this->render();
        $this->render(...$args);
        $this->render('/site/missing');
        $this->renderFile('missing');
        $this->{$dynamic}('missing');
        $view->render('missing');
        $field->render('missing');
        $baseWidget->render('missing');
        $unionWidget->render('missing');
    }
}
