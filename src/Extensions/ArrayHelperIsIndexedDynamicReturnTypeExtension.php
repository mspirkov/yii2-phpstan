<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ArrayHelperAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\Type;
use yii\helpers\BaseArrayHelper;

/**
 * Resolves `BaseArrayHelper::isIndexed()` to `true` or `false` when the type tells whether all the keys of the array are
 * integers, or whether it's a list with `$consecutive` set to `true`. An empty array is indexed.
 *
 * @internal
 */
final class ArrayHelperIsIndexedDynamicReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    private ArrayHelperAnalyzer $arrayHelperAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ArrayHelperAnalyzer $arrayHelperAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->arrayHelperAnalyzer = $arrayHelperAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    public function getClass(): string
    {
        return BaseArrayHelper::class;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === ArrayHelperAnalyzer::METHOD_IS_INDEXED;
    }

    public function getTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall $methodCall,
        Scope $scope
    ): ?Type {
        if (!$this->arrayHelperAnalyzer->hasPlainArguments($methodCall, 1, 2)) {
            return null;
        }

        if (!$this->arrayHelperAnalyzer->hasBaseMethods($methodCall, $scope, [ArrayHelperAnalyzer::METHOD_IS_INDEXED])) {
            return null;
        }

        $args = $methodCall->getArgs();
        $type = $scope->getType($args[0]->value);
        if ($this->expressionTypeAnalyzer->isNever($type)) {
            return null;
        }

        $consecutiveType = isset($args[1])
            ? $scope->getType($args[1]->value)->toBoolean()
            : new ConstantBooleanType(false);

        $result = $this->arrayHelperAnalyzer->checkArrays(
            $type,
            fn(Type $arrayType): TrinaryLogic => $this->check($arrayType, $consecutiveType)
        );

        return $result->maybe() ? null : new ConstantBooleanType($result->yes());
    }

    private function check(Type $arrayType, Type $consecutiveType): TrinaryLogic
    {
        $hasOnlyIntegerKeys = $this->arrayHelperAnalyzer->hasStringKey($arrayType)->negate();

        // An array with a string key isn't indexed in either mode
        if ($hasOnlyIntegerKeys->no() || $consecutiveType->isFalse()->yes()) {
            return $hasOnlyIntegerKeys;
        }

        $isList = $this->isList($arrayType);

        return $consecutiveType->isTrue()->yes()
            ? $isList
            : TrinaryLogic::extremeIdentity($hasOnlyIntegerKeys, $isList);
    }

    private function isList(Type $arrayType): TrinaryLogic
    {
        $isList = $arrayType->isList();

        // PHPStan doesn't take `array{a?: int}` for a list, though it may be empty
        return $isList->no() && !$arrayType->isIterableAtLeastOnce()->yes() ? TrinaryLogic::createMaybe() : $isList;
    }
}
