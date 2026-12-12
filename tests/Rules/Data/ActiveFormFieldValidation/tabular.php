<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ActiveFormFieldValidation;

use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveFormFieldValidation\ContactModel;
use yii\widgets\ActiveForm;

function withTabularPrefix(ActiveForm $form, ContactModel $model): void
{
    $form->field($model, '[0]name');
    $form->field($model, '[0]nickname');
}

function withTabularSuffix(ActiveForm $form, ContactModel $model): void
{
    $form->field($model, 'phone[0]');
    $form->field($model, 'status[0]');
}

function withTabularPrefixAndSuffix(ActiveForm $form, ContactModel $model): void
{
    $form->field($model, '[0][1]name[2][3]');
    $form->field($model, '[0]fullName[1]');
}

function withInvalidAttributeExpression(ActiveForm $form, ContactModel $model): void
{
    $form->field($model, '[0]');
}
