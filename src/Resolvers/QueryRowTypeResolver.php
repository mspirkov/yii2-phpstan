<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\QueryAnalyzer;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\db\ActiveQuery;

/**
 * Resolves the array shape of a row that an `ActiveQuery` returns with `asArray()`, from the chain of calls on `find()`
 * of a model or a method of `trustedActiveQueryMethods` that builds the query.
 *
 * @internal
 *
 * @phpstan-import-type DbConnection from DbConnectionAnalyzer
 * @phpstan-import-type QueryContext from QueryExpressionTypeResolver
 */
final class QueryRowTypeResolver
{
    private const METHOD_SELECT = 'select';

    /** @var list<string> the lowercase names of the methods that add keys to a row or take its columns from elsewhere */
    private const UNKNOWN_ROW_METHODS = [
        'addselect',
        'from',
        'inverseof',
        'union',
        'withquery',
    ];

    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private DbConnectionAnalyzer $dbConnectionAnalyzer;

    private QueryAnalyzer $queryAnalyzer;

    private QueryAttributeTypeResolver $queryAttributeTypeResolver;

    private QueryColumnResolver $queryColumnResolver;

    private QueryExpressionTypeResolver $queryExpressionTypeResolver;

    private QueryRelationResolver $queryRelationResolver;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        DbConnectionAnalyzer $dbConnectionAnalyzer,
        QueryAnalyzer $queryAnalyzer,
        QueryAttributeTypeResolver $queryAttributeTypeResolver,
        QueryColumnResolver $queryColumnResolver,
        QueryExpressionTypeResolver $queryExpressionTypeResolver,
        QueryRelationResolver $queryRelationResolver
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->dbConnectionAnalyzer = $dbConnectionAnalyzer;
        $this->queryAnalyzer = $queryAnalyzer;
        $this->queryAttributeTypeResolver = $queryAttributeTypeResolver;
        $this->queryColumnResolver = $queryColumnResolver;
        $this->queryExpressionTypeResolver = $queryExpressionTypeResolver;
        $this->queryRelationResolver = $queryRelationResolver;
    }

    /**
     * Returns `null` when the chain doesn't tell the columns or the relations.
     *
     * @param DbConnection $connection
     */
    public function resolve(Expr $query, array $connection, Scope $scope): ?Type
    {
        $calls = $this->queryAnalyzer->findCallsAfterFind($query, $scope);
        if ($calls === null || array_intersect(self::UNKNOWN_ROW_METHODS, array_keys($calls)) !== []) {
            return null;
        }

        $select = $calls[self::METHOD_SELECT][0] ?? null;
        $columns = $select === null ? [] : $this->queryColumnResolver->resolveSelectedColumns($select, $scope);
        $relations = $this->queryRelationResolver->resolveLoadedRelations($calls, $scope);
        if ($columns === null || $relations === null) {
            return null;
        }

        $modelQueryType = $scope->getType($this->queryAnalyzer->getChainRoot($query, $scope));
        $modelClass = $this->activeRecordRelationAnalyzer->resolveQueryModelClass($modelQueryType);

        // A subclass may have other columns and override the getters of the relations
        $canFindSubclass = $this->queryAnalyzer->canFindSubclass($query, $scope);
        $relationTypes = $this->resolveRelationTypes($canFindSubclass ? null : $modelClass, $relations, $scope);
        if ($canFindSubclass && $columns === []) {
            $relationTypes['hasUnknownKeys'] = true;
        }

        return $this->buildRow(
            $columns,
            $relationTypes,
            [
                'queryType' => $modelQueryType,
                'connection' => $connection,
                'isGrouped' => $this->queryAnalyzer->isGrouped($query, $scope),
                'canHaveForeignRows' => $this->queryAnalyzer->canHaveForeignRows($query, $scope),
            ],
            $scope
        );
    }

    /**
     * @param array<string, string|null> $columns the columns by their keys, empty for all the columns of the model
     * @param array{types: array<string, Type>, hasUnknownKeys: bool} $relations
     * @param QueryContext $context
     */
    private function buildRow(
        array $columns,
        array $relations,
        array $context,
        Scope $scope
    ): ?Type {
        if ($columns === []) {
            $names = $this->queryAttributeTypeResolver->findAttributeNames($context['queryType'], $scope);
            $columns = array_combine($names, $names);
        }

        if ($columns === []) {
            return null;
        }

        $builder = ConstantArrayTypeBuilder::createEmpty();
        foreach ($columns as $key => $column) {
            $value = $this->queryExpressionTypeResolver->resolve($column, $context, $scope);
            $valueType = $value['valueType'] ?? new MixedType();
            if ($value['isNullable']) {
                $valueType = TypeCombinator::addNull($valueType);
            }

            $builder->setOffsetValueType(new ConstantStringType($key), $valueType);
        }

        // A relation replaces the column of the same name
        foreach ($relations['types'] as $name => $relationType) {
            $builder->setOffsetValueType(new ConstantStringType($name), $relationType);
        }

        if ($relations['hasUnknownKeys']) {
            $builder->makeUnsealed(new StringType(), new MixedType());
        }

        return $builder->getArray();
    }

    /**
     * Resolves the relations of the model itself, with their sub-relations inside them.
     *
     * @param array<string, array{isPlain: bool, hasVia: bool}> $relations by the path from the model
     *
     * @return array{types: array<string, Type>, hasUnknownKeys: bool} the types by the name of the relation, and whether
     * the relations may add other keys to the row
     */
    private function resolveRelationTypes(?ClassReflection $modelClass, array $relations, Scope $scope): array
    {
        $types = [];
        $hasUnknownKeys = false;
        foreach ($relations as $path => $options) {
            if (strpos($path, '.') !== false) {
                continue;
            }

            $relation = $modelClass === null
                ? null
                : $this->queryRelationResolver->resolveGetter($modelClass, $path, $scope);

            $hasUnknownKeys = $hasUnknownKeys || $relation === null || $relation['hasVia'] || $options['hasVia'];
            $types[$path] = $relation !== null && $relation['hasPlainRows'] && $options['isPlain']
                ? $this->resolveRelationType($relation, $this->getSubRelations($relations, $path), $scope)
                : new MixedType();
        }

        return ['types' => $types, 'hasUnknownKeys' => $hasUnknownKeys];
    }

    /**
     * @param array<string, array{isPlain: bool, hasVia: bool}> $relations
     *
     * @return array<string, array{isPlain: bool, hasVia: bool}> the relations under the given one, by the path from its model
     */
    private function getSubRelations(array $relations, string $name): array
    {
        $subRelations = [];
        foreach ($relations as $path => $options) {
            $segments = explode('.', $path, 2);
            if ($segments[0] === $name && isset($segments[1])) {
                $subRelations[$segments[1]] = $options;
            }
        }

        return $subRelations;
    }

    /**
     * @param array{modelClass: ClassReflection, isMultiple: bool, hasPlainRows: bool, hasVia: bool} $relation
     * @param array<string, array{isPlain: bool, hasVia: bool}> $subRelations
     */
    private function resolveRelationType(array $relation, array $subRelations, Scope $scope): Type
    {
        // Yii loads a relation on the connection of its own model, even when the query itself runs on another one
        $relatedClass = $relation['modelClass'];
        $rowType = $this->buildRow(
            [],
            $this->resolveRelationTypes($relatedClass, $subRelations, $scope),
            [
                'queryType' => new GenericObjectType(ActiveQuery::class, [new ObjectType($relatedClass->getName())]),
                'connection' => $this->dbConnectionAnalyzer->resolveModelConnection($relatedClass, $scope),
                'isGrouped' => false,
                'canHaveForeignRows' => false,
            ],
            $scope
        );

        $rowType ??= new ArrayType(new StringType(), new MixedType());

        return $relation['isMultiple']
            ? new ArrayType(new MixedType(), $rowType)
            : TypeCombinator::addNull($rowType);
    }
}
