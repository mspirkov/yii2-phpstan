<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ArrayHelperAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ArrayHelperValueResolver;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\helpers\BaseArrayHelper;

/**
 * Resolves `BaseArrayHelper::getColumn()` to the passed array with each element replaced by what `getValue()` finds in
 * it. An element whose value can't be resolved becomes `mixed`, while the keys are still known.
 *
 * @internal
 */
final class ArrayHelperGetColumnDynamicReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    /**
     * The methods of `BaseArrayHelper` whose lookup rules are followed, so a subclass mustn't override them.
     */
    private const LOOKUP_METHODS = [
        ArrayHelperAnalyzer::METHOD_GET_COLUMN,
        ArrayHelperAnalyzer::METHOD_GET_VALUE,
        ArrayHelperAnalyzer::METHOD_KEY_EXISTS,
    ];

    private ArrayHelperAnalyzer $arrayHelperAnalyzer;

    private ArrayHelperValueResolver $arrayHelperValueResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ArrayHelperAnalyzer $arrayHelperAnalyzer,
        ArrayHelperValueResolver $arrayHelperValueResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->arrayHelperAnalyzer = $arrayHelperAnalyzer;
        $this->arrayHelperValueResolver = $arrayHelperValueResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    public function getClass(): string
    {
        return BaseArrayHelper::class;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === ArrayHelperAnalyzer::METHOD_GET_COLUMN;
    }

    public function getTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall $methodCall,
        Scope $scope
    ): ?Type {
        if (!$this->arrayHelperAnalyzer->hasPlainArguments($methodCall)) {
            return null;
        }

        if (!$this->arrayHelperAnalyzer->hasBaseMethods($methodCall, $scope, self::LOOKUP_METHODS)) {
            return null;
        }

        $args = $methodCall->getArgs();
        $arrayType = $scope->getType($args[0]->value);
        if ($this->expressionTypeAnalyzer->isNever($arrayType) || !$arrayType->isArray()->yes()) {
            return null;
        }

        $nameType = $scope->getType($args[1]->value);
        $columnType = $arrayType->mapValueType(
            fn(Type $elementType): Type => $this->resolveElement($elementType, $nameType, $scope)
        );

        $keepKeysType = isset($args[2]) ? $scope->getType($args[2]->value)->toBoolean() : new ConstantBooleanType(true);
        if ($keepKeysType->isTrue()->yes()) {
            return $columnType;
        }

        $listType = $columnType->getValuesArray();

        return $keepKeysType->isFalse()->yes() ? $listType : TypeCombinator::union($columnType, $listType);
    }

    private function resolveElement(Type $elementType, Type $nameType, Scope $scope): Type
    {
        // An array that can't have elements, or the extra keys of a sealed array shape, have `never` as the value type
        if ($this->expressionTypeAnalyzer->isNever($elementType)) {
            return $elementType;
        }

        $valueType = $this->arrayHelperValueResolver->resolve($elementType, $nameType, new NullType(), $scope, null);

        return $valueType ?? new MixedType();
    }
}
