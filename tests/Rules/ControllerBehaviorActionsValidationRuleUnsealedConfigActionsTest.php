<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\ControllerBehaviorActionsValidationRule;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ControllerBehaviorActionsValidation\UnsealedConfigController;

/**
 * @extends AbstractTestCase<ControllerBehaviorActionsValidationRule>
 */
final class ControllerBehaviorActionsValidationRuleUnsealedConfigActionsTest extends AbstractTestCase
{
    public function testRuleFindsActionsWithUnsealedConfigShape(): void
    {
        $this->analyse(
            [self::getDataFilePath('unsealed-config-actions')],
            [
                [
                    sprintf(
                        'Action "missing" referenced in the "actions" option of yii\filters\VerbFilter does not exist in controller %s.',
                        UnsealedConfigController::class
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
