<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Rules;

use MSpirkov\Yii2\PHPStan\Rules\ActiveRecordConditionValidationRule;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordConditionValidation\Product;

/**
 * @extends AbstractTestCase<ActiveRecordConditionValidationRule>
 */
final class ActiveRecordConditionValidationRuleQueryResultsTest extends AbstractTestCase
{
    public function testRuleAcceptsNumericStringsFromQueries(): void
    {
        $this->analyse(
            [self::getDataFilePath('query-results/code')],
            [
                [sprintf('Value for attribute "id" on ActiveRecord %s in findAll() condition must be int, string given.', Product::class), 24],
            ],
        );
    }

    public static function getAdditionalConfigFiles(): array
    {
        return array_merge(parent::getAdditionalConfigFiles(), [
            self::getConfigFilePath('query-results'),
        ]);
    }

    protected static function getRuleClass(): string
    {
        return ActiveRecordConditionValidationRule::class;
    }
}
