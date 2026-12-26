<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryAnalyzer;
use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\Variable;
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
    private const METHOD_HAS_MANY = 'hasMany';
    private const METHOD_HAS_ONE = 'hasOne';
    private const METHOD_VIA = 'via';
    private const METHOD_WITH = 'with';

    /** @var list<string> the lowercase names of the methods that join relations and then load them as `with()` does */
    private const JOIN_METHODS = ['innerjoinwith', 'joinwith'];

    private const PARAMETER_EAGER_LOADING = 'eagerLoading';
    private const EAGER_LOADING_ARG_POSITION = 1;

    /** @var list<string> the methods through which a relation query is run and builds the rows */
    private const QUERY_METHODS = ['createCommand', 'createModels', 'populate', 'populateRelation'];

    /** @var list<string> the lowercase names of the methods by which a getter changes the rows of its relation */
    private const ROW_METHODS = [
        'addselect',
        'asarray',
        'from',
        'innerjoinwith',
        'inverseof',
        'join',
        'joinwith',
        'rightjoin',
        'select',
        'union',
        'with',
        'withquery',
    ];

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private ClassNodeFinder $classNodeFinder;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private QueryAnalyzer $queryAnalyzer;

    private ReflectionProvider $reflectionProvider;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        ClassNodeFinder $classNodeFinder,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        QueryAnalyzer $queryAnalyzer,
        ReflectionProvider $reflectionProvider
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->queryAnalyzer = $queryAnalyzer;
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
        $getterName = 'get' . ucfirst($relationName);
        if (!$modelClass->hasNativeMethod($getterName)) {
            return null;
        }

        $relationMethods = [self::METHOD_HAS_MANY, self::METHOD_HAS_ONE];
        if (!$this->expressionTypeAnalyzer->hasMethodsOf($modelClass, ActiveRecord::class, $relationMethods)) {
            return null;
        }

        $declaringClass = $modelClass->getNativeMethod($getterName)->getDeclaringClass();
        $expr = $this->classNodeFinder->findSingleReturnExpression($declaringClass, $getterName);

        $methodNames = [];
        while ($expr instanceof MethodCall && $expr->name instanceof Identifier && $expr->var instanceof MethodCall) {
            $methodNames[] = $expr->name->toLowerString();
            $expr = $expr->var;
        }

        if (!$expr instanceof MethodCall || !$expr->name instanceof Identifier || !$this->isThis($expr->var)) {
            return null;
        }

        $relationMethod = $expr->name->toLowerString();
        if (!in_array($relationMethod, array_map('strtolower', $relationMethods), true)) {
            return null;
        }

        $relatedClass = $this->resolveRelatedClass($expr, $declaringClass);
        if ($relatedClass === null || !$this->hasYiiMethods($relatedClass, $methodNames, $scope)) {
            return null;
        }

        return [
            'modelClass' => $relatedClass,
            'isMultiple' => $relationMethod === strtolower(self::METHOD_HAS_MANY),
            'hasPlainRows' => array_intersect(self::ROW_METHODS, $methodNames) === [],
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
                $entries[] = [
                    'name' => $key,
                    'isPlain' => false,
                    'hasVia' => $this->canCallVia($this->findArrayItem($arrayExpr, $key, $scope)),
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
     * Returns the value by the key, or `null` when the array isn't written in place.
     */
    private function findArrayItem(Expr $arrayExpr, string $key, Scope $scope): ?Expr
    {
        $value = null;
        foreach ($arrayExpr instanceof Array_ ? $arrayExpr->items : [] as $item) {
            if ($item->key === null) {
                continue;
            }

            if ($this->expressionValueResolver->getSingleStringValue($item->key, $scope) === $key) {
                $value = $item->value;
            }
        }

        return $value;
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
     * Whether Yii itself declares the methods called on the query of the related model and those that run it.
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

        foreach ($methodNames as $methodName) {
            if (!$this->queryAnalyzer->isYiiMethod($queryType, $methodName, $scope)) {
                return false;
            }
        }

        return true;
    }

    private function isThis(Expr $expr): bool
    {
        return $expr instanceof Variable && $expr->name === 'this';
    }
}
