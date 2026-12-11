<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\ControllerBehaviorActionsValidationRule;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ControllerBehaviorActionsValidation\PostController;

/**
 * @extends AbstractTestCase<ControllerBehaviorActionsValidationRule>
 */
final class ControllerBehaviorActionsValidationRuleVendorActionsTest extends AbstractTestCase
{
    public function testRuleFindsActionsMappedByVendorController(): void
    {
        $this->analyse(
            [self::getDataFilePath('vendor-actions')],
            [
                [
                    sprintf(
                        'Action "missing" referenced in the "actions" option of yii\filters\VerbFilter does not exist in controller %s.',
                        PostController::class
                    ),
                    20,
                ],
            ],
        );
    }

    protected static function getRuleClass(): string
    {
        return ControllerBehaviorActionsValidationRule::class;
    }
}
