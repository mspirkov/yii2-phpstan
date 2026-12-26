<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ArrayHelperAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ArrayColumnResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\ArrayHelperValueResolver;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Accessory\NonEmptyArrayType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\helpers\BaseArrayHelper;

/**
 * Resolves the keys and values of `BaseArrayHelper::map()`. It reads them through `array_column()` when both names are
 * strings without a dot and there's no group, and through `getValue()` otherwise. The two differ in the rows that lack
 * a key or a value, so a call that may do either resolves to both results.
 *
 * @internal
 */
final class ArrayHelperMapDynamicReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    /**
     * The methods of `BaseArrayHelper` whose lookup rules are followed, so a subclass mustn't override them.
     */
    private const LOOKUP_METHODS = [
        ArrayHelperAnalyzer::METHOD_GET_VALUE,
        ArrayHelperAnalyzer::METHOD_KEY_EXISTS,
        ArrayHelperAnalyzer::METHOD_MAP,
    ];

    private ArrayColumnResolver $arrayColumnResolver;

    private ArrayHelperAnalyzer $arrayHelperAnalyzer;

    private ArrayHelperValueResolver $arrayHelperValueResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ArrayColumnResolver $arrayColumnResolver,
        ArrayHelperAnalyzer $arrayHelperAnalyzer,
        ArrayHelperValueResolver $arrayHelperValueResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->arrayColumnResolver = $arrayColumnResolver;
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
        return $methodReflection->getName() === ArrayHelperAnalyzer::METHOD_MAP;
    }

    public function getTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall $methodCall,
        Scope $scope
    ): ?Type {
        if (!$this->arrayHelperAnalyzer->hasPlainArguments($methodCall, 3, 4)) {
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

        if ($arrayType->isIterableAtLeastOnce()->no()) {
            return $this->createEmptyArrayType();
        }

        $fromType = $scope->getType($args[1]->value);
        $toType = $scope->getType($args[2]->value);
        $groupType = isset($args[3]) ? $scope->getType($args[3]->value) : new NullType();
        $isColumn = $this->isColumnName($fromType)->and($this->isColumnName($toType), $groupType->isNull());

        $types = [];
        if (!$isColumn->no()) {
            $types[] = $this->resolveColumn($arrayType, $fromType, $toType, $scope);
        }

        if (!$isColumn->yes()) {
            $types[] = $this->resolveValues($arrayType, $fromType, $toType, $groupType, $scope);
        }

        return TypeCombinator::union(...$types);
    }

    /**
     * Whether the name is a string without a dot, which `map()` passes to `array_column()`.
     */
    private function isColumnName(Type $nameType): TrinaryLogic
    {
        $names = $nameType->getConstantStrings();
        if ($names === []) {
            return $nameType->isString()->and(TrinaryLogic::createMaybe());
        }

        $results = [];
        foreach ($names as $name) {
            $results[] = TrinaryLogic::createFromBoolean(strpos($name->getValue(), '.') === false);
        }

        return TrinaryLogic::extremeIdentity(...$results);
    }

    private function resolveColumn(Type $arrayType, Type $fromType, Type $toType, Scope $scope): Type
    {
        $rowType = $arrayType->getIterableValueType();
        $valueColumn = $this->arrayColumnResolver->resolve($rowType, $toType, $scope);
        if ($this->expressionTypeAnalyzer->isNever($valueColumn['type'])) {
            return $this->createEmptyArrayType();
        }

        // A row without the key is appended under the next integer
        $keyColumn = $this->arrayColumnResolver->resolve($rowType, $fromType, $scope);
        $keyType = $keyColumn['isInEveryRow']
            ? $keyColumn['type']
            : TypeCombinator::union($keyColumn['type'], new IntegerType());

        return $this->createArrayType(
            $keyType,
            $valueColumn['type'],
            $valueColumn['isInEveryRow'] && $arrayType->isIterableAtLeastOnce()->yes()
        );
    }

    private function resolveValues(
        Type $arrayType,
        Type $fromType,
        Type $toType,
        Type $groupType,
        Scope $scope
    ): Type {
        $rowType = $arrayType->getIterableValueType();
        $isNonEmpty = $arrayType->isIterableAtLeastOnce()->yes();
        $keyType = $this->resolveValue($rowType, $fromType, $scope);
        $valueType = $this->resolveValue($rowType, $toType, $scope);

        $types = [];
        if (!$groupType->isNull()->no()) {
            $types[] = $this->createArrayType($keyType, $valueType, $isNonEmpty);
        }

        if (!$groupType->isNull()->yes()) {
            $types[] = $this->createArrayType(
                $this->resolveValue($rowType, TypeCombinator::removeNull($groupType), $scope),
                $this->createArrayType($keyType, $valueType, true),
                $isNonEmpty
            );
        }

        return TypeCombinator::union(...$types);
    }

    private function resolveValue(Type $rowType, Type $nameType, Scope $scope): Type
    {
        $valueType = $this->arrayHelperValueResolver->resolve($rowType, $nameType, new NullType(), $scope, null);

        return $valueType ?? new MixedType();
    }

    private function createArrayType(Type $keyType, Type $valueType, bool $isNonEmpty): Type
    {
        // A value that can't be a key, like an object, has no key type
        $anyKeyType = TypeCombinator::union(new IntegerType(), new StringType());
        $arrayKeyType = $keyType->toArrayKey();
        $arrayType = new ArrayType(
            $anyKeyType->isSuperTypeOf($arrayKeyType)->yes() ? $arrayKeyType : new MixedType(),
            $valueType
        );

        return $isNonEmpty ? TypeCombinator::intersect($arrayType, new NonEmptyArrayType()) : $arrayType;
    }

    private function createEmptyArrayType(): Type
    {
        return ConstantArrayTypeBuilder::createEmpty()->getArray();
    }
}
