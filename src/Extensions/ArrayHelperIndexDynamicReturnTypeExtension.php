<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use Closure;
use MSpirkov\Yii2\PHPStan\Analyzers\ArrayHelperAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\TypeFactory;
use MSpirkov\Yii2\PHPStan\Resolvers\ArrayHelperValueResolver;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use yii\helpers\BaseArrayHelper;

/**
 * Resolves the keys, the elements and the groups of `BaseArrayHelper::index()`. Every group adds a level of arrays, and
 * the innermost ones hold the elements: under their keys, or as a list when the key is `null`.
 *
 * @internal
 */
final class ArrayHelperIndexDynamicReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    /**
     * The methods of `BaseArrayHelper` whose lookup rules are followed, so a subclass mustn't override them.
     */
    private const LOOKUP_METHODS = [
        ArrayHelperAnalyzer::METHOD_GET_VALUE,
        ArrayHelperAnalyzer::METHOD_INDEX,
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
        return $methodReflection->getName() === ArrayHelperAnalyzer::METHOD_INDEX;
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

        if ($arrayType->isIterableAtLeastOnce()->no()) {
            return TypeFactory::createEmptyArray();
        }

        $groupLists = isset($args[2]) ? $this->findGroupLists($scope->getType($args[2]->value)) : [[]];
        if ($groupLists === null) {
            return null;
        }

        $keyType = $scope->getType($args[1]->value);
        $types = [];
        foreach ($groupLists as $groupTypes) {
            if (!$keyType->isNull()->no()) {
                $types[] = $this->resolveIndex($arrayType, new NullType(), $groupTypes, $scope);
            }

            if (!$keyType->isNull()->yes()) {
                $types[] = $this->resolveIndex($arrayType, TypeCombinator::removeNull($keyType), $groupTypes, $scope);
            }
        }

        return TypeCombinator::union(...$types);
    }

    /**
     * The groups that the argument may pass, a list for each of its possible values, or `null` when they can't be told
     * or differ in number.
     *
     * @return list<list<Type>>|null
     */
    private function findGroupLists(Type $groupsType): ?array
    {
        $groupLists = [];

        // An array shape with optional keys is flattened into the shapes with and without them
        foreach (TypeUtils::flattenTypes($groupsType) as $memberType) {
            // PHPStan doesn't tell what a `Closure` without a signature is cast to
            if ($this->expressionTypeAnalyzer->isTypeOf($memberType, Closure::class)) {
                $groupLists[] = [$memberType];

                continue;
            }

            // `index()` casts the argument to an array, so a single group and `null` are allowed as well
            $shapes = $memberType->toArray()->getConstantArrays();
            if ($shapes === []) {
                return null;
            }

            foreach ($shapes as $shape) {
                if ($shape->isUnsealed()->yes()) {
                    return null;
                }

                $groupLists[] = array_values($shape->getValueTypes());
            }
        }

        // PHPStan merges arrays of different depths into one whose values are both elements and groups
        if (count(array_unique(array_map('count', $groupLists))) > 1) {
            return null;
        }

        return $groupLists;
    }

    /**
     * @param list<Type> $groupTypes
     */
    private function resolveIndex(Type $arrayType, Type $keyType, array $groupTypes, Scope $scope): Type
    {
        $elementType = $arrayType->getIterableValueType();
        $isNonEmpty = $arrayType->isIterableAtLeastOnce()->yes();
        if ($groupTypes === []) {
            // Without groups, a `null` key discards every element
            if ($keyType->isNull()->yes()) {
                return TypeFactory::createEmptyArray();
            }

            return $this->resolveKeyedElements($elementType, $keyType, $isNonEmpty, $scope);
        }

        // A group is only created for an element, so the arrays inside the outermost one have at least one group
        $type = $keyType->isNull()->yes()
            ? TypeFactory::createNonEmptyList($elementType)
            : $this->resolveKeyedElements($elementType, $keyType, true, $scope);

        foreach (array_reverse($groupTypes) as $index => $groupType) {
            $type = TypeFactory::createArray(
                $this->resolveValue($elementType, $groupType, $scope),
                $type,
                $isNonEmpty || $index < count($groupTypes) - 1
            );
        }

        return $type;
    }

    /**
     * @param bool $hasElements Whether there is at least one element to put into the array
     */
    private function resolveKeyedElements(Type $elementType, Type $keyType, bool $hasElements, Scope $scope): Type
    {
        $valueType = $this->resolveValue($elementType, $keyType, $scope);

        // An element whose key is `null` is discarded, though the groups created for it stay
        if ($valueType->isNull()->yes()) {
            return TypeFactory::createEmptyArray();
        }

        return TypeFactory::createArray(
            $this->castFloat(TypeCombinator::removeNull($valueType)),
            $elementType,
            $hasElements && $valueType->isNull()->no()
        );
    }

    /**
     * `index()` turns a float key into a string like '1.5', while PHP would truncate it to an integer. A string like '1'
     * still becomes an integer key.
     */
    private function castFloat(Type $keyType): Type
    {
        if ($keyType->isFloat()->no()) {
            return $keyType;
        }

        return TypeCombinator::union(
            TypeCombinator::remove($keyType, new FloatType()),
            new IntegerType(),
            new StringType()
        );
    }

    private function resolveValue(Type $elementType, Type $nameType, Scope $scope): Type
    {
        $valueType = $this->arrayHelperValueResolver->resolve($elementType, $nameType, new NullType(), $scope, null);

        return $valueType ?? new MixedType();
    }
}
