<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\ArrayHelperAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectPropertyAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use PHPStan\Analyser\Scope;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\base\BaseObject;

/**
 * Resolves the value that `array_column()` reads from a row. Unlike `BaseArrayHelper::getValue()`, it skips a row
 * without the value and reads the properties of an `ArrayAccess` object, never its elements. PHPStan's own extension
 * adds the type of the elements, which is `mixed` for a model.
 *
 * @internal
 */
final class ArrayColumnResolver
{
    private ArrayHelperAnalyzer $arrayHelperAnalyzer;

    private ArrayHelperValueResolver $arrayHelperValueResolver;

    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ArrayHelperAnalyzer $arrayHelperAnalyzer,
        ArrayHelperValueResolver $arrayHelperValueResolver,
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->arrayHelperAnalyzer = $arrayHelperAnalyzer;
        $this->arrayHelperValueResolver = $arrayHelperValueResolver;
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    /**
     * @return array{type: Type, isInEveryRow: bool} the type is `never` when no row has the value
     */
    public function resolve(Type $rowType, Type $nameType, Scope $scope): array
    {
        $names = $nameType->getConstantStrings();
        if ($names === []) {
            return $this->createUnknownColumn();
        }

        $columns = [];
        foreach ($names as $name) {
            $columns[] = $this->resolveArrays($rowType, $name->getValue());
            foreach ($this->arrayHelperAnalyzer->getNonArrayMemberTypes($rowType) as $memberType) {
                $columns[] = $this->resolveNonArray($memberType, $name->getValue(), $scope);
            }
        }

        return [
            'type' => TypeCombinator::union(...array_column($columns, 'type')),
            'isInEveryRow' => !in_array(false, array_column($columns, 'isInEveryRow'), true),
        ];
    }

    /**
     * @return array{type: Type, isInEveryRow: bool}
     */
    private function resolveArrays(Type $rowType, string $name): array
    {
        $arrayType = $this->arrayHelperAnalyzer->keepArrays($rowType);
        $offsetType = $this->arrayHelperAnalyzer->createOffsetType($name);
        if ($this->expressionTypeAnalyzer->isNever($arrayType)) {
            return ['type' => $arrayType, 'isInEveryRow' => true];
        }

        $hasOffset = $arrayType->hasOffsetValueType($offsetType);

        return [
            'type' => $hasOffset->no() ? new NeverType() : $arrayType->getOffsetValueType($offsetType),
            'isInEveryRow' => $hasOffset->yes(),
        ];
    }

    /**
     * @return array{type: Type, isInEveryRow: bool}
     */
    private function resolveNonArray(Type $rowType, string $name, Scope $scope): array
    {
        if ($rowType->isObject()->no()) {
            return ['type' => new NeverType(), 'isInEveryRow' => false];
        }

        if (!$rowType->isObject()->yes()) {
            return $this->createUnknownColumn();
        }

        $type = $this->arrayHelperValueResolver->resolveProperty($rowType, $name, $scope, null);
        if ($type === null) {
            return $this->createUnknownColumn();
        }

        if ($this->baseObjectPropertyAnalyzer->hasDeclaredProperty($rowType, $name)) {
            return ['type' => $type, 'isInEveryRow' => true];
        }

        // Other properties are read only when `__isset()` returns `true`, which the class may not even have
        if (!$this->expressionTypeAnalyzer->isTypeOf($rowType, BaseObject::class)) {
            return ['type' => $type, 'isInEveryRow' => false];
        }

        // `__isset()` of Yii's classes returns `false` for `null`, so a row with it is skipped
        return ['type' => TypeCombinator::removeNull($type), 'isInEveryRow' => $type->isNull()->no()];
    }

    /**
     * @return array{type: Type, isInEveryRow: bool}
     */
    private function createUnknownColumn(): array
    {
        return ['type' => new MixedType(), 'isInEveryRow' => false];
    }
}
