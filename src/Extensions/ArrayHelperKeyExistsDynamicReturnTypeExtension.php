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
 * Resolves `BaseArrayHelper::keyExists()` to `true` when the array has the key, and to `false` when the value is
 * neither an array that may have it nor an `ArrayAccess` object. A union of keys resolves only when all of them do the
 * same.
 *
 * @internal
 */
final class ArrayHelperKeyExistsDynamicReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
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
        return $methodReflection->getName() === ArrayHelperAnalyzer::METHOD_KEY_EXISTS;
    }

    public function getTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall $methodCall,
        Scope $scope
    ): ?Type {
        $offsetTypes = $this->arrayHelperAnalyzer->findKeyExistsOffsetTypes($methodCall, $scope);
        if ($offsetTypes === null) {
            return null;
        }

        $arrayType = $scope->getType($methodCall->getArgs()[1]->value);
        if ($this->expressionTypeAnalyzer->isNever($arrayType)) {
            return null;
        }

        $results = [];
        foreach ($offsetTypes as $offsetType) {
            $results[] = $this->arrayHelperAnalyzer->hasKey($arrayType, $offsetType);
        }

        $result = TrinaryLogic::extremeIdentity(...$results);

        return $result->maybe() ? null : new ConstantBooleanType($result->yes());
    }
}
