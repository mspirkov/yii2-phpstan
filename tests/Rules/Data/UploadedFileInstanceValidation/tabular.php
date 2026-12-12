<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\UploadedFileInstanceValidation;

use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\UploadedFileInstanceValidation\UploadForm;
use yii\web\UploadedFile;

function validTabularFormUsage(UploadForm $model): void
{
    UploadedFile::getInstance($model, '[0]imageFile');
    UploadedFile::getInstances($model, 'imageFile[0]');
}

function invalidTabularFormUsage(UploadForm $model): void
{
    UploadedFile::getInstance($model, '[0]imagefile');
    UploadedFile::getInstances($model, 'imageFiles[0]');
}
