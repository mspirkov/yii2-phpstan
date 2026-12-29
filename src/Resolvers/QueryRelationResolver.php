<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectPropertyAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryCallAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryClassMethodAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryMethodAnalyzer;
use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Trackers\FileDependencyTracker;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\Type;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * Resolves the relations that `with()` and `joinWith()` load together with the rows of an `ActiveQuery`, and the model
 * and the multiplicity of a relation, read from the declaration of its getter.
 *
 * @internal
 */
final class QueryRelationResolver
{
    private const METHOD_FIND = 'find';
    private const METHOD_HAS_MANY = 'hasmany';
    private const METHOD_VIA = 'via';
    private const METHOD_WITH = 'with';

    /** @var list<string> the lowercase names of the methods that join relations and then load them as `with()` does */
    private const JOIN_METHODS = ['innerjoinwith', 'joinwith'];

    private const PARAMETER_EAGER_LOADING = 'eagerLoading';
    private const EAGER_LOADING_ARG_POSITION = 1;

    /** @var list<string> the methods through which a relation query is run and builds the rows */
    private const QUERY_METHODS = ['createCommand', 'createModels', 'populate', 'populateRelation', 'prepare'];

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private ClassNodeFinder $classNodeFinder;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private FileDependencyTracker $fileDependencyTracker;

    private QueryCallAnalyzer $queryCallAnalyzer;

    private QueryClassMethodAnalyzer $queryClassMethodAnalyzer;

    private QueryMethodAnalyzer $queryMethodAnalyzer;

    private ReflectionProvider $reflectionProvider;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        ClassNodeFinder $classNodeFinder,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        FileDependencyTracker $fileDependencyTracker,
        QueryCallAnalyzer $queryCallAnalyzer,
        QueryClassMethodAnalyzer $queryClassMethodAnalyzer,
        QueryMethodAnalyzer $queryMethodAnalyzer,
        ReflectionProvider $reflectionProvider
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->fileDependencyTracker = $fileDependencyTracker;
        $this->queryCallAnalyzer = $queryCallAnalyzer;
        $this->queryClassMethodAnalyzer = $queryClassMethodAnalyzer;
        $this->queryMethodAnalyzer = $queryMethodAnalyzer;
        $this->reflectionProvider = $reflectionProvider;
    }

    /**
     * Returns the dotted paths of the relations that the calls load, e.g. `author` and `author.city` for
     * `author.city`, or `null` when a path is unknown. `isPlain` tells whether the getter alone defines the query, without
     * a callback, and `hasVia` whether the callback may call `via()`.
     *
     * @param array<string, non-empty-list<MethodCall>> $calls the calls of the chain by their lowercase names
     *
     * @return array<string, array{isPlain: bool, hasVia: bool}>|null
     */
    public function resolveLoadedRelations(array $calls, Scope $scope): ?array
    {
        $entryLists = [];
        foreach ($calls[self::METHOD_WITH] ?? [] as $call) {
            $entryLists[] = $this->resolveEntries($call->getArgs(), $scope);
        }

        foreach (self::JOIN_METHODS as $methodName) {
            foreach ($calls[$methodName] ?? [] as $call) {
                $entryLists[] = $this->resolveJoinEntries($call->getArgs(), $scope);
            }
        }

        $relations = [];
        foreach ($entryLists as $entries) {
            if ($entries === null) {
                return null;
            }

            foreach ($entries as $entry) {
                $path = '';
                foreach (explode('.', $entry['name']) as $name) {
                    $path = $path === '' ? $name : $path . '.' . $name;
                    $relations[$path] ??= ['isPlain' => true, 'hasVia' => false];
                }

                // A callback customizes only the last relation of the path
                $relations[$path] = [
                    'isPlain' => $relations[$path]['isPlain'] && $entry['isPlain'],
                    'hasVia' => $relations[$path]['hasVia'] || $entry['hasVia'],
                ];
            }
        }

        return $relations;
    }

    /**
     * Returns `null` when the getter does more than return `hasOne()` or `hasMany()` with calls of Yii's own methods.
     * `hasPlainRows` tells whether these calls leave the rows of the relation with the columns of its table, and
     * `hasVia` whether the relation also adds the one it goes through to the row, as `via()` does and `viaTable()`
     * doesn't.
     *
     * @return array{modelClass: ClassReflection, isMultiple: bool, hasPlainRows: bool, hasVia: bool}|null
     */
    public function resolveGetter(ClassReflection $modelClass, string $relationName, Scope $scope): ?array
    {
        $getterName = $this->baseObjectPropertyAnalyzer->getGetterName($relationName);
        if (!$modelClass->hasNativeMethod($getterName)) {
            return null;
        }

        if (!$this->activeRecordRelationAnalyzer->hasYiiRelationMethods($modelClass)) {
            return null;
        }

        $this->fileDependencyTracker->trackMethod($modelClass, $getterName, $scope);
        $declaringClass = $modelClass->getNativeMethod($getterName)->getDeclaringClass();
        $expr = $this->classNodeFinder->findSingleReturnExpression($declaringClass, $getterName);

        $methodNames = [];
        while ($expr instanceof MethodCall && $expr->name instanceof Identifier && $expr->var instanceof MethodCall) {
            $methodNames[] = $expr->name->toLowerString();
            $expr = $expr->var;
        }

        if (!$expr instanceof MethodCall || !$expr->name instanceof Identifier) {
            return null;
        }

        if (!$this->expressionValueResolver->isThisExpression($expr->var)) {
            return null;
        }

        $relationMethod = $expr->name->toLowerString();
        if (!$this->activeRecordRelationAnalyzer->isRelationMethodName($relationMethod)) {
            return null;
        }

        $relatedClass = $this->resolveRelatedClass($expr, $declaringClass);
        if ($relatedClass === null || !$this->hasYiiMethods($relatedClass, $methodNames, $scope)) {
            return null;
        }

        return [
            'modelClass' => $relatedClass,
            'isMultiple' => $relationMethod === self::METHOD_HAS_MANY,
            'hasPlainRows' => !$this->queryClassMethodAnalyzer->canChangeRows($methodNames),
            'hasVia' => in_array(self::METHOD_VIA, $methodNames, true),
        ];
    }

    /**
     * Resolves the relations that `joinWith()` or `innerJoinWith()` loads, not only joins.
     *
     * @param array<Arg> $args
     *
     * @return list<array{name: string, isPlain: bool, hasVia: bool}>|null
     */
    private function resolveJoinEntries(array $args, Scope $scope): ?array
    {
        $eagerLoadingType = null;
        foreach ($args as $i => $arg) {
            if ($arg->unpack) {
                return null;
            }

            $isPositional = $arg->name === null && $i === self::EAGER_LOADING_ARG_POSITION;
            if ($isPositional || ($arg->name !== null && $arg->name->toString() === self::PARAMETER_EAGER_LOADING)) {
                $eagerLoadingType = $scope->getType($arg->value);
            }
        }

        if ($eagerLoadingType !== null && $eagerLoadingType->isFalse()->yes()) {
            return [];
        }

        if (!isset($args[0]) || $args[0]->name !== null) {
            return null;
        }

        $entries = $this->resolveEntries([$args[0]], $scope);
        if ($entries === null) {
            return null;
        }

        foreach ($entries as $i => $entry) {
            $entries[$i]['name'] = $this->activeRecordRelationAnalyzer->stripAlias($entry['name']);
        }

        if ($eagerLoadingType === null || $eagerLoadingType->isTrue()->yes()) {
            return $entries;
        }

        // A list of names loads only the relations in it
        $eagerNames = $this->resolveEagerNames($eagerLoadingType);

        return $eagerNames === null ? null : array_values(array_filter(
            $entries,
            static fn(array $entry): bool => in_array($entry['name'], $eagerNames, true)
        ));
    }

    /**
     * @return list<string>|null
     */
    private function resolveEagerNames(Type $eagerLoadingType): ?array
    {
        $constantArrays = $eagerLoadingType->getConstantArrays();
        if (count($constantArrays) !== 1 || !$eagerLoadingType->isConstantArray()->yes()) {
            return null;
        }

        $array = $constantArrays[0];
        if ($array->getOptionalKeys() !== [] || $array->isUnsealed()->yes()) {
            return null;
        }

        $entries = $this->resolvePlainEntries(array_values($array->getValueTypes()));

        return $entries === null ? null : array_column($entries, 'name');
    }

    /**
     * @param array<Arg> $args
     *
     * @return list<array{name: string, isPlain: bool, hasVia: bool}>|null
     */
    private function resolveEntries(array $args, Scope $scope): ?array
    {
        $types = [];
        foreach ($args as $arg) {
            if ($arg->unpack) {
                return null;
            }

            $types[] = $scope->getType($arg->value);
        }

        // An array in the first argument is the whole list
        if ($types !== [] && !$types[0]->isArray()->no()) {
            $constantArrays = $types[0]->getConstantArrays();

            return count($constantArrays) === 1 && $types[0]->isConstantArray()->yes()
                ? $this->resolveArrayEntries($constantArrays[0], $args[0]->value, $scope)
                : null;
        }

        return $this->resolvePlainEntries($types);
    }

    /**
     * @return list<array{name: string, isPlain: bool, hasVia: bool}>|null
     */
    private function resolveArrayEntries(ConstantArrayType $array, Expr $arrayExpr, Scope $scope): ?array
    {
        if ($array->getOptionalKeys() !== [] || $array->isUnsealed()->yes()) {
            return null;
        }

        $entries = [];
        $plainTypes = [];
        foreach ($array->getKeyTypes() as $i => $keyType) {
            $key = $keyType->getValue();
            if (is_string($key)) {
                // The value is a callback that customizes the query
                $callback = $this->expressionValueResolver->findArrayItemValue($arrayExpr, $key, $scope);
                $entries[] = [
                    'name' => $key,
                    'isPlain' => false,
                    'hasVia' => $this->canCallVia($callback),
                ];
            } else {
                $plainTypes[] = $array->getValueTypes()[$i];
            }
        }

        $plainEntries = $this->resolvePlainEntries($plainTypes);

        return $plainEntries === null ? null : array_merge($entries, $plainEntries);
    }

    /**
     * @param list<Type> $types
     *
     * @return list<array{name: string, isPlain: bool, hasVia: bool}>|null
     */
    private function resolvePlainEntries(array $types): ?array
    {
        $entries = [];
        foreach ($types as $type) {
            $strings = $type->getConstantStrings();
            if (count($strings) !== 1 || !$type->isString()->yes()) {
                return null;
            }

            $entries[] = ['name' => $strings[0]->getValue(), 'isPlain' => true, 'hasVia' => false];
        }

        return $entries;
    }

    /**
     * Whether the callback has a call of `via()` or of an unknown method. The body of anything but a closure is unknown.
     */
    private function canCallVia(?Expr $callback): bool
    {
        if (!$callback instanceof Closure && !$callback instanceof ArrowFunction) {
            return true;
        }

        $call = (new NodeFinder())->findFirst($callback->getStmts(), static function (Node $node): bool {
            if (!$node instanceof MethodCall && !$node instanceof NullsafeMethodCall) {
                return false;
            }

            return !$node->name instanceof Identifier || $node->name->toLowerString() === self::METHOD_VIA;
        });

        return $call !== null;
    }

    private function resolveRelatedClass(MethodCall $relationCall, ClassReflection $declaringClass): ?ClassReflection
    {
        $classArg = $relationCall->args[0] ?? null;
        if (!$classArg instanceof Arg) {
            return null;
        }

        $className = $this->expressionValueResolver->getSingleInitializerStringValue(
            $classArg->value,
            InitializerExprContext::fromClassReflection($declaringClass)
        );

        if ($className === null || !$this->expressionTypeAnalyzer->isClassNameOf($className, ActiveRecord::class)) {
            return null;
        }

        return $this->reflectionProvider->getClass($className);
    }

    /**
     * Whether Yii itself declares the methods called on the query of the related model and those that run it, and
     * `find()` of the model returns that query without setting up its rows.
     *
     * @param list<string> $methodNames
     */
    private function hasYiiMethods(ClassReflection $relatedClass, array $methodNames, Scope $scope): bool
    {
        $queryType = $relatedClass->getMethod(self::METHOD_FIND, $scope)->getOnlyVariant()->getReturnType();
        $queryClass = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType($queryType, ActiveQuery::class);
        if ($queryClass === null) {
            return false;
        }

        if (!$this->expressionTypeAnalyzer->hasMethodsOf($queryClass, ActiveQuery::class, self::QUERY_METHODS)) {
            return false;
        }

        $query = $this->queryMethodAnalyzer->resolveFind($relatedClass, $scope);
        if ($query === null) {
            return false;
        }

        if ($this->queryCallAnalyzer->canHideOverrides($query, $queryType, $methodNames, $scope)) {
            return false;
        }

        return $this->queryClassMethodAnalyzer->areYiiMethods($queryType, $methodNames, $scope);
    }
}
