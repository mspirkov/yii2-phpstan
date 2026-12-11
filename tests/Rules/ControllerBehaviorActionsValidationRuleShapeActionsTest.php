<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\ControllerBehaviorActionsValidationRule;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ControllerBehaviorActionsValidation\ShapeController;

/**
 * @extends AbstractTestCase<ControllerBehaviorActionsValidationRule>
 */
final class ControllerBehaviorActionsValidationRuleShapeActionsTest extends AbstractTestCase
{
    public function testRuleFindsActionsDeclaredByArrayShape(): void
    {
        $this->analyse(
            [self::getDataFilePath('shape-actions')],
            [
                [
                    sprintf(
                        'Action "missing" referenced in the "actions" option of yii\filters\VerbFilter does not exist in controller %s.',
                        ShapeController::class
                    ),
                    22,
                ],
            ],
        );
    }

    protected static function getRuleClass(): string
    {
        return ControllerBehaviorActionsValidationRule::class;
    }
}
