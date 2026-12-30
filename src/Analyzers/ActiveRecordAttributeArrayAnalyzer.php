<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Factories\ErrorFactory;
use MSpirkov\Yii2\PHPStan\Factories\TypeFactory;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use MSpirkov\Yii2\PHPStan\Rules\Identifiers;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use yii\db\ActiveRecord;
use yii\db\ExpressionInterface;

/**
 * Checks an array of attribute values passed to an ActiveRecord class, e.g. a condition of `findAll()` or the
 * attributes of `updateAll()`: that its keys are attributes of the class and its values fit their types.
 *
 * @internal
 */
final class ActiveRecordAttributeArrayAnalyzer
{
    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    public function __construct(
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        ExpressionValueResolver $expressionValueResolver
    ) {
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
    }

    /**
     * Checks the items with a constant string key. With `$allowArrayValue`, as in a condition, a value may also be an
     * array of values for the attribute. `$argDescription` names the array in the messages.
     *
     * @param value-of<Identifiers::LIST> $identifier
     *
     * @return list<IdentifierRuleError>
     */
    public function validateAttributeValues(
        Array_ $array,
        ClassReflection $classReflection,
        Scope $scope,
        string $argDescription,
        bool $allowArrayValue,
        string $identifier
    ): array {
        $errors = [];

        foreach ($array->items as $item) {
            if ($item->unpack || $item->key === null) {
                continue;
            }

            $attributeName = $this->expressionValueResolver->getSingleStringValue($item->key, $scope);
            if ($attributeName === null) {
                continue;
            }

            if ($this->baseObjectPropertyAnalyzer->isUnknownAttribute($classReflection, $attributeName)) {
                $errors[] = ErrorFactory::create(
                    sprintf(
                        'Unknown attribute "%s" for ActiveRecord %s in %s.',
                        $attributeName,
                        $classReflection->getName(),
                        $argDescription
                    ),
                    $identifier,
                    $item->key->getStartLine()
                );

                continue;
            }

            $errors = array_merge(
                $errors,
                $this->validateAttributeValueType(
                    $classReflection,
                    $attributeName,
                    $item,
                    $scope,
                    $argDescription,
                    $allowArrayValue,
                    $identifier
                )
            );
        }

        return $errors;
    }

    /**
     * @param value-of<Identifiers::LIST> $identifier
     *
     * @return list<IdentifierRuleError>
     */
    private function validateAttributeValueType(
        ClassReflection $classReflection,
        string $attributeName,
        ArrayItem $item,
        Scope $scope,
        string $argDescription,
        bool $allowArrayValue,
        string $identifier
    ): array {
        $instanceProperty = $this->baseObjectPropertyAnalyzer->findInstanceProperty(
            $classReflection,
            $attributeName,
            $scope
        );

        if ($instanceProperty === null || !$instanceProperty->isWritable()) {
            return [];
        }

        $expectedType = $instanceProperty->getWritableType();
        $actualType = $scope->getType($item->value);

        // In a condition, an array value makes an `IN` condition over its elements
        if ($allowArrayValue && $actualType->isArray()->yes()) {
            $actualType = $actualType->getIterableValueType();
        }

        if ($expectedType instanceof MixedType || $actualType instanceof MixedType) {
            return [];
        }

        // The query builder writes a DB expression, e.g. `new Expression('NOW()')`, into the SQL instead of binding it
        $acceptedType = TypeCombinator::union($expectedType, new ObjectType(ExpressionInterface::class));

        if (!$acceptedType->accepts($actualType, true)->no()) {
            return [];
        }

        if ($this->isNumericStringForNumber($classReflection, $expectedType, $actualType)) {
            return [];
        }

        return [
            ErrorFactory::create(
                sprintf(
                    'Value for attribute "%s" on ActiveRecord %s in %s must be %s, %s given.',
                    $attributeName,
                    $classReflection->getName(),
                    $argDescription,
                    $expectedType->describe(VerbosityLevel::typeOnly()),
                    $actualType->describe(VerbosityLevel::typeOnly())
                ),
                $identifier,
                $item->value->getStartLine()
            ),
        ];
    }

    /**
     * Checks whether the value for a number attribute is a numeric string, or may be one, as in `numeric-string|false`.
     * A plain `string` isn't.
     */
    private function isNumericStringForNumber(
        ClassReflection $classReflection,
        Type $expectedType,
        Type $actualType
    ): bool {
        // The value goes into the SQL without getting into a model, and the database converts it to the type of the
        // column, while MongoDB stores and compares values with their types
        if (!$classReflection->is(ActiveRecord::class)) {
            return false;
        }

        if ($expectedType->isInteger()->no() && $expectedType->isFloat()->no()) {
            return false;
        }

        // `accepts()` can't tell a plain string here: `numeric-string` maybe accepts it. Removing `numeric-string`
        // changes only a type that includes numeric strings explicitly
        $otherType = TypeCombinator::remove($actualType, TypeFactory::createNumericString());

        return !$otherType->equals($actualType);
    }
}
