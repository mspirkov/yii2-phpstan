<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ActiveRecordAttributeTypeResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\ConfigMethodArrayResolver;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\Accessory\NonEmptyArrayType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\IntegerType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use yii\db\BaseActiveRecord;

/**
 * Resolves `BaseActiveRecord::attributes()` to a list of the attribute names: those that the model declares in its
 * property tags or, when it overrides the method, e.g. for Redis, those that the override returns. The order of the
 * names is unknown, since the tags may list them in another order than the table.
 *
 * @internal
 */
final class ActiveRecordAttributesDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private ActiveRecordAttributeTypeResolver $activeRecordAttributeTypeResolver;

    private ConfigMethodArrayResolver $configMethodArrayResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ActiveRecordAttributeTypeResolver $activeRecordAttributeTypeResolver,
        ConfigMethodArrayResolver $configMethodArrayResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->activeRecordAttributeTypeResolver = $activeRecordAttributeTypeResolver;
        $this->configMethodArrayResolver = $configMethodArrayResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    public function getClass(): string
    {
        return BaseActiveRecord::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === ActiveRecordAttributeTypeResolver::METHOD_ATTRIBUTES;
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope
    ): ?Type {
        $nameTypes = [];
        foreach (TypeUtils::flattenTypes(TypeCombinator::removeNull($scope->getType($methodCall->var))) as $modelType) {
            $modelNameTypes = $this->findNameTypes($modelType, $scope);
            if ($modelNameTypes === []) {
                return null;
            }

            $nameTypes = array_merge($nameTypes, $modelNameTypes);
        }

        return TypeCombinator::intersect(
            new ArrayType(new IntegerType(), TypeCombinator::union(...$nameTypes)),
            new AccessoryArrayListType(),
            new NonEmptyArrayType()
        );
    }

    /**
     * @return list<Type> empty when the names are unknown
     */
    private function findNameTypes(Type $modelType, Scope $scope): array
    {
        $modelClass = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType($modelType, BaseActiveRecord::class);

        // The subclasses of an abstract model are for different tables, whose other columns it doesn't declare
        if ($modelClass === null || $modelClass->isAbstract()) {
            return [];
        }

        $names = $this->activeRecordAttributeTypeResolver->findNames($modelClass, $scope);
        if ($names !== []) {
            return array_map(static fn(string $name): Type => new ConstantStringType($name), $names);
        }

        return $this->findReturnedNameTypes($modelClass);
    }

    /**
     * Returns the names from the arrays that the model's own `attributes()` returns.
     *
     * @return list<Type> empty when one of the arrays isn't a list of constant names or has none
     */
    private function findReturnedNameTypes(ClassReflection $modelClass): array
    {
        $methodName = ActiveRecordAttributeTypeResolver::METHOD_ATTRIBUTES;

        // An array shape in the `@return` tag is already more precise than a list
        $returnType = $modelClass->getNativeMethod($methodName)->getOnlyVariant()->getReturnType();
        if ($returnType->isConstantArray()->yes()) {
            return [];
        }

        $nameTypes = [];
        foreach ($this->configMethodArrayResolver->resolve($modelClass, $methodName) ?? [] as $names) {
            $types = array_values($names);
            if ($types === [] || $types !== $names) {
                return [];
            }

            foreach ($types as $type) {
                if ($type->getConstantStrings() === []) {
                    return [];
                }
            }

            $nameTypes = array_merge($nameTypes, $types);
        }

        return $nameTypes;
    }
}
