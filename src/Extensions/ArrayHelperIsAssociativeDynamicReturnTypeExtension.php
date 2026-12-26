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
 * Resolves `BaseArrayHelper::isAssociative()` to `true` or `false` when the type tells whether all the keys of the
 * array are strings, or at least one of them with `$allStrings` set to `false`. An empty array isn't associative.
 *
 * @internal
 */
final class ArrayHelperIsAssociativeDynamicReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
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
        return $methodReflection->getName() === ArrayHelperAnalyzer::METHOD_IS_ASSOCIATIVE;
    }

    public function getTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall $methodCall,
        Scope $scope
    ): ?Type {
        if (!$this->arrayHelperAnalyzer->hasPlainArguments($methodCall, 1, 2)) {
            return null;
        }

        if (!$this->arrayHelperAnalyzer->hasBaseMethods($methodCall, $scope, [ArrayHelperAnalyzer::METHOD_IS_ASSOCIATIVE])) {
            return null;
        }

        $args = $methodCall->getArgs();
        $type = $scope->getType($args[0]->value);
        if ($this->expressionTypeAnalyzer->isNever($type)) {
            return null;
        }

        $allStringsType = isset($args[1])
            ? $scope->getType($args[1]->value)->toBoolean()
            : new ConstantBooleanType(true);

        $result = $this->arrayHelperAnalyzer->checkArrays(
            $type,
            fn(Type $arrayType): TrinaryLogic => $this->check($arrayType, $allStringsType)
        );

        return $result->maybe() ? null : new ConstantBooleanType($result->yes());
    }

    private function check(Type $arrayType, Type $allStringsType): TrinaryLogic
    {
        $hasStringKey = $this->arrayHelperAnalyzer->hasStringKey($arrayType);

        // Without a string key, the array isn't associative in either mode, even if it's empty
        if ($hasStringKey->no() || $allStringsType->isFalse()->yes()) {
            return $hasStringKey;
        }

        $hasOnlyStringKeys = $arrayType->isIterableAtLeastOnce()->and(
            $this->arrayHelperAnalyzer->hasIntegerKey($arrayType)->negate()
        );

        return $allStringsType->isTrue()->yes()
            ? $hasOnlyStringKeys
            : TrinaryLogic::extremeIdentity($hasOnlyStringKeys, $hasStringKey);
    }
}
