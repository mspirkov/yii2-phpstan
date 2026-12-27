<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ActiveRecordAttributeTypeResolver;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use yii\db\BaseActiveRecord;

/**
 * Resolves `BaseActiveRecord::getAttribute()` to the type that the model declares for the attribute, the same one that
 * reading it as a property has.
 *
 * @internal
 */
final class ActiveRecordGetAttributeDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private const METHOD_GET_ATTRIBUTE = 'getAttribute';

    private ActiveRecordAttributeTypeResolver $activeRecordAttributeTypeResolver;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ActiveRecordAttributeTypeResolver $activeRecordAttributeTypeResolver,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->activeRecordAttributeTypeResolver = $activeRecordAttributeTypeResolver;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    public function getClass(): string
    {
        return BaseActiveRecord::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === self::METHOD_GET_ATTRIBUTE;
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope
    ): ?Type {
        $nameArg = $methodCall->getArgs()[0] ?? null;
        if ($nameArg === null) {
            return null;
        }

        $names = $scope->getType($nameArg->value)->getConstantStrings();
        if ($names === []) {
            return null;
        }

        $types = [];
        foreach (TypeUtils::flattenTypes(TypeCombinator::removeNull($scope->getType($methodCall->var))) as $modelType) {
            foreach ($names as $name) {
                $type = $this->findAttributeType($modelType, $name->getValue(), $scope);
                if ($type === null) {
                    return null;
                }

                $types[] = $type;
            }
        }

        return TypeCombinator::union(...$types);
    }

    private function findAttributeType(Type $modelType, string $name, Scope $scope): ?Type
    {
        $modelClass = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType($modelType, BaseActiveRecord::class);
        if ($modelClass === null) {
            return null;
        }

        // An overriding method may return something else than the attribute
        $hasBaseMethod = $this->expressionTypeAnalyzer->hasMethodsOf(
            $modelClass,
            BaseActiveRecord::class,
            [self::METHOD_GET_ATTRIBUTE]
        );

        if (!$hasBaseMethod) {
            return null;
        }

        return $this->activeRecordAttributeTypeResolver->findType($modelClass, $name, $scope);
    }
}
