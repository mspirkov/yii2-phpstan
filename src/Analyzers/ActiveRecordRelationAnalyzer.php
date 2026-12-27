<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use yii\db\ActiveQuery;
use yii\db\ActiveQueryInterface;
use yii\db\ActiveRecord;
use yii\db\BaseActiveRecord;

/**
 * Resolves the model an `ActiveQuery` is for and the relations a model declares through its `get<Relation>()` getters.
 *
 * @internal
 */
final class ActiveRecordRelationAnalyzer
{
    /** @var list<class-string> */
    private const GENERIC_DEFAULT_CLASSES = [ActiveRecord::class, BaseActiveRecord::class];
    private const ACTIVE_QUERY_MODEL_TEMPLATE_NAME = 'T';

    /** @var list<string> the methods by which a getter declares a relation */
    private const RELATION_METHODS = ['hasMany', 'hasOne'];

    /** The pattern by which `ActiveQuery::joinWith()` splits `relation alias` and `relation AS alias` */
    private const ALIASED_RELATION_PATTERN = '/^(.*?)(?:\s+AS\s+|\s+)(\w+)$/i';

    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    /**
     * Returns the `T` of `ActiveQuery<T>`, which may also be an array type or an unresolved template type.
     */
    public function getQueryModelType(Type $queryType): Type
    {
        return $queryType->getTemplateType(ActiveQuery::class, self::ACTIVE_QUERY_MODEL_TEMPLATE_NAME);
    }

    /**
     * Returns the model class from the `T` of `ActiveQuery<T>`, or `null` when it isn't a single known model.
     */
    public function resolveQueryModelClass(Type $queryType): ?ClassReflection
    {
        $templateType = $this->getQueryModelType($queryType);

        // An unresolved template type stands for any subclass of its bound, not the bound itself.
        if ($templateType->hasTemplateOrLateResolvableType()) {
            return null;
        }

        $classReflection = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType(
            $templateType,
            BaseActiveRecord::class
        );

        // A base class names no particular model, e.g. `ActiveRecord` from the template default of a bare `ActiveQuery`
        if (
            $classReflection === null
            || in_array($classReflection->getName(), self::GENERIC_DEFAULT_CLASSES, true)
        ) {
            return null;
        }

        return $classReflection;
    }

    /**
     * Whether the method, named in any case, is `hasOne()` or `hasMany()`.
     */
    public function isRelationMethodName(string $methodName): bool
    {
        return in_array(strtolower($methodName), array_map('strtolower', self::RELATION_METHODS), true);
    }

    /**
     * Whether the model declares its relations through Yii's own `hasOne()` and `hasMany()`, without overriding them.
     */
    public function hasYiiRelationMethods(ClassReflection $modelClass): bool
    {
        return $this->expressionTypeAnalyzer->hasMethodsOf($modelClass, ActiveRecord::class, self::RELATION_METHODS);
    }

    /**
     * Checks whether the model has a `get<Relation>()` getter that may return a query.
     */
    public function hasRelation(
        ClassReflection $classReflection,
        string $relationName,
        Scope $scope
    ): bool {
        $methodName = $this->baseObjectPropertyAnalyzer->getGetterName($relationName);
        if (!$classReflection->hasMethod($methodName)) {
            return false;
        }

        $methodReturnType = $this->getMethodReturnType($classReflection, $methodName, $scope);

        // A getter without a declared return type may still return a query
        return !(new ObjectType(ActiveQueryInterface::class))->isSuperTypeOf($methodReturnType)->no();
    }

    /**
     * Returns the model class of a relation that `hasRelation()` found, or `null` when it isn't a single known model.
     */
    public function resolveRelatedClass(
        ClassReflection $classReflection,
        string $relationName,
        Scope $scope
    ): ?ClassReflection {
        $methodName = $this->baseObjectPropertyAnalyzer->getGetterName($relationName);
        $returnType = $this->getMethodReturnType($classReflection, $methodName, $scope);
        $relatedClass = $this->resolveQueryModelClass($returnType);
        if ($relatedClass !== null) {
            return $relatedClass;
        }

        // Without a generic query type, the model is read from the property, e.g. `@property-read Tag[] $tags`
        $property = $this->baseObjectPropertyAnalyzer->findInstanceProperty(
            $classReflection,
            $relationName,
            $scope
        );

        if ($property === null) {
            return null;
        }

        $propertyType = $property->getReadableType();
        if ($propertyType->isArray()->yes()) {
            $propertyType = $propertyType->getIterableValueType();
        }

        return $this->expressionTypeAnalyzer->getSingleClassReflectionOfType(
            $propertyType,
            BaseActiveRecord::class
        );
    }

    /**
     * Returns the name of the relation without the alias that `joinWith()` takes after it.
     */
    public function stripAlias(string $relationName): string
    {
        return preg_match(self::ALIASED_RELATION_PATTERN, $relationName, $matches) === 1 ? $matches[1] : $relationName;
    }

    private function getMethodReturnType(
        ClassReflection $classReflection,
        string $methodName,
        Scope $scope
    ): Type {
        return ParametersAcceptorSelector::selectFromTypes(
            [],
            $classReflection->getMethod($methodName, $scope)->getVariants(),
            false
        )->getReturnType();
    }
}
