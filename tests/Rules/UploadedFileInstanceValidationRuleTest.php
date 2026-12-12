<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\UploadedFileInstanceValidationRule;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\Common\MixinAttributeModel;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\UploadedFileInstanceValidation\UploadForm;

/**
 * @extends AbstractTestCase<UploadedFileInstanceValidationRule>
 */
final class UploadedFileInstanceValidationRuleTest extends AbstractTestCase
{
    public function testRule(): void
    {
        $this->analyse(
            [self::getDataFilePath('code')],
            [
                [sprintf('Unknown attribute "imagefile" for model %s in getInstance() call.', UploadForm::class), 26],
                [sprintf('Unknown attribute "imageFiles" for model %s in getInstances() call.', UploadForm::class), 27],
                [sprintf('Unknown attribute "nickname" for model %s in getInstance() call.', MixinAttributeModel::class), 37],
            ],
        );
    }

    public function testRuleChecksTabularAttributes(): void
    {
        $this->analyse(
            [self::getDataFilePath('tabular')],
            [
                [sprintf('Unknown attribute "imagefile" for model %s in getInstance() call.', UploadForm::class), 16],
                [sprintf('Unknown attribute "imageFiles" for model %s in getInstances() call.', UploadForm::class), 17],
            ],
        );
    }

    protected static function getRuleClass(): string
    {
        return UploadedFileInstanceValidationRule::class;
    }
}
