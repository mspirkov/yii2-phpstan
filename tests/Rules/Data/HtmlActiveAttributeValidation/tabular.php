<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\HtmlActiveAttributeValidation;

use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\HtmlActiveAttributeValidation\ContactModel;
use yii\helpers\Html;

function validTabularUsage(ContactModel $model): void
{
    Html::activeLabel($model, '[0]name');
    Html::activeTextInput($model, 'email[0]');
    Html::activeInput('text', $model, '[0][1]name[2][3]');
}

function invalidTabularUsage(ContactModel $model): void
{
    Html::activeLabel($model, '[0]nmae');
    Html::activeTextInput($model, 'nickname[0]');
    Html::activeInput('text', $model, '[0][1]nmae[2][3]');
}
