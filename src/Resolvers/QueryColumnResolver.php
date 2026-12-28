<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\QueryMethodAnalyzer;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Type;

/**
 * Resolves the columns that an `ActiveQuery` returns: the one it selects first, from the `select()` in the chain of
 * calls that builds it, all the columns of a `select()`, or the one in an argument, e.g. of `max()`.
 *
 * @internal
 */
final class QueryColumnResolver
{
    private const METHOD_SELECT = 'select';

    /** A column with or without a table, whose key in a row is the name of the column */
    private const COLUMN_PATTERN = '/^(?:\w+\.)?([a-z_]\w*)$/iD';

    /** The patterns by which `Query::normalizeSelect()` splits a string and finds the alias of a column */
    private const COLUMN_SEPARATOR_PATTERN = '/\s*,\s*/';
    private const ALIASED_COLUMN_PATTERN = '/^(.*?)(?i:\s+as\s+|\s+)([a-z_][\w\-]*)$/iD';

    /** @var list<string> the lowercase names of the methods that keep the selected columns and their tables */
    private const NEUTRAL_METHODS = [
        'addgroupby',
        'addorderby',
        'addparams',
        'alias',
        'andfiltercompare',
        'andfilterhaving',
        'andfilterwhere',
        'andhaving',
        'andoncondition',
        'andwhere',
        'asarray',
        'cache',
        'distinct',
        'emulateexecution',
        'filterhaving',
        'filterwhere',
        'groupby',
        'having',
        'indexby',
        'innerjoin',
        'innerjoinwith',
        'join',
        'joinwith',
        'leftjoin',
        'limit',
        'nocache',
        'offset',
        'oncondition',
        'orderby',
        'orfilterhaving',
        'orfilterwhere',
        'orhaving',
        'oroncondition',
        'orwhere',
        'params',
        'rightjoin',
        'where',
        'with',
    ];

    private QueryMethodAnalyzer $queryMethodAnalyzer;

    public function __construct(QueryMethodAnalyzer $queryMethodAnalyzer)
    {
        $this->queryMethodAnalyzer = $queryMethodAnalyzer;
    }

    /**
     * Returns the definition of the column without its alias, e.g. `id` or `MAX(id)`, or `null` when the chain doesn't
     * tell it.
     */
    public function resolveFirstColumn(Expr $query, Scope $scope): ?string
    {
        while ($query instanceof MethodCall && $query->name instanceof Identifier) {
            $methodName = $query->name->toLowerString();

            // A query class may change the selected columns in its own methods
            if (!$this->queryMethodAnalyzer->isYiiMethod($scope->getType($query->var), $methodName, $scope)) {
                return null;
            }

            if ($methodName === self::METHOD_SELECT) {
                return $this->resolveSelect($query, $scope);
            }

            if (!in_array($methodName, self::NEUTRAL_METHODS, true)) {
                return null;
            }

            $query = $query->var;
        }

        return null;
    }

    /**
     * Returns the definition of the column in the argument, e.g. `id` or `LENGTH(title)`, or `null` when it's missing
     * or unknown.
     */
    public function resolveArgument(?Arg $arg, Scope $scope): ?string
    {
        if ($arg === null || $arg->unpack) {
            return null;
        }

        return $this->findString($scope->getType($arg->value));
    }

    /**
     * Returns the definitions of the columns of the `select()` call, e.g. `id` or `MAX(id)`, by their keys in a row, with
     * `null` for an unknown one. Empty when the call selects all columns, and `null` when the keys are unknown.
     *
     * @return array<string, string|null>|null
     */
    public function resolveSelectedColumns(MethodCall $select, Scope $scope): ?array
    {
        $definitions = $this->findDefinitions($select, $scope);

        return $definitions === null ? null : $this->resolveDefinitions($definitions);
    }

    /**
     * Returns the definitions of the columns from which `column()` takes the keys and the values when `indexBy()` names a
     * column, with `null` for an unknown one. It reads both from a row, in which the last column of a name wins.
     *
     * @param MethodCall|null $select the call that selects the columns, `null` when the query selects all of them
     *
     * @return array{key: string|null, value: string|null}
     */
    public function resolveIndexedColumns(?MethodCall $select, string $indexColumn, Scope $scope): array
    {
        $definitions = $select === null ? [] : $this->findDefinitions($select, $scope);
        if ($definitions === null) {
            return ['key' => null, 'value' => null];
        }

        if ($definitions === []) {
            return ['key' => $indexColumn, 'value' => null];
        }

        // Yii adds the column of the keys to a single selected one
        if (count($definitions) === 1) {
            $definitions[] = $indexColumn;
        }

        $names = [];
        $columns = [];
        foreach ($definitions as $alias => $definition) {
            $column = $this->resolveNamedColumn($alias, $definition);
            $names[] = $column['name'];

            // A column of an unknown name may replace any of those before it
            if ($column['name'] === null) {
                $columns = [];

                continue;
            }

            $columns[$column['name']] = $column['definition'];
        }

        // Yii leaves out the table, the part before the first dot
        $indexName = explode('.', $indexColumn, 2)[1] ?? $indexColumn;

        return [
            'key' => $columns[$indexName] ?? null,
            'value' => $names[0] === null ? null : $columns[$names[0]] ?? null,
        ];
    }

    /**
     * Returns the name of the column in a row, which is `null` when it's unknown, and its definition without the alias.
     * An expression without an alias is named by itself, as in MySQL.
     *
     * @param int|string $alias
     *
     * @return array{name: string|null, definition: string|null}
     */
    private function resolveNamedColumn($alias, ?string $definition): array
    {
        if (is_string($alias) || $definition === null) {
            return ['name' => is_string($alias) ? $alias : null, 'definition' => $definition];
        }

        if (preg_match(self::ALIASED_COLUMN_PATTERN, $definition, $matches) === 1) {
            return ['name' => $matches[2], 'definition' => $matches[1]];
        }

        return [
            'name' => preg_match(self::COLUMN_PATTERN, $definition, $matches) === 1 ? $matches[1] : $definition,
            'definition' => $definition,
        ];
    }

    /**
     * Returns the definitions in the `select()` call as they are, by their aliases when they're the keys of an array, with
     * `null` for one that isn't a known string, or `null` when the call doesn't tell how many there are.
     *
     * @return array<string|null>|null
     */
    private function findDefinitions(MethodCall $select, Scope $scope): ?array
    {
        $arg = $select->getArgs()[0] ?? null;
        if ($arg === null || $arg->unpack || $arg->name !== null) {
            return null;
        }

        $columnsType = $scope->getType($arg->value);
        $strings = $columnsType->getConstantStrings();
        if (count($strings) === 1 && $columnsType->isString()->yes()) {
            return $this->splitColumns($strings[0]->getValue());
        }

        $constantArrays = $columnsType->getConstantArrays();
        if (count($constantArrays) !== 1 || !$columnsType->isConstantArray()->yes()) {
            return null;
        }

        if ($constantArrays[0]->getOptionalKeys() !== [] || $constantArrays[0]->isUnsealed()->yes()) {
            return null;
        }

        $definitions = [];
        $valueTypes = $constantArrays[0]->getValueTypes();
        foreach ($constantArrays[0]->getKeyTypes() as $i => $keyType) {
            $definitions[$keyType->getValue()] = $this->findString($valueTypes[$i]);
        }

        return $definitions;
    }

    /**
     * @param array<string|null> $definitions `null` for a definition that isn't a known string
     *
     * @return array<string, string|null>|null
     */
    private function resolveDefinitions(array $definitions): ?array
    {
        $columns = [];
        foreach ($definitions as $alias => $definition) {
            if (is_string($alias)) {
                $columns[$alias] = $definition;

                continue;
            }

            // The key of an expression without an alias depends on the driver
            if ($definition === null) {
                return null;
            }

            if (preg_match(self::ALIASED_COLUMN_PATTERN, $definition, $matches) === 1) {
                $columns[$matches[2]] = $matches[1];

                continue;
            }

            if (preg_match(self::COLUMN_PATTERN, $definition, $matches) !== 1) {
                return null;
            }

            $columns[$matches[1]] = $definition;
        }

        return $columns;
    }

    private function resolveSelect(MethodCall $select, Scope $scope): ?string
    {
        $arg = $select->getArgs()[0] ?? null;
        if ($arg === null || $arg->unpack || $arg->name !== null) {
            return null;
        }

        $columnsType = $scope->getType($arg->value);
        $constantArrays = $columnsType->getConstantArrays();
        if (count($constantArrays) === 1 && $columnsType->isConstantArray()->yes()) {
            // An optional first item leaves the first column unknown
            if ($constantArrays[0]->isOptionalKey(0)) {
                return null;
            }

            $columnType = $constantArrays[0]->getValueTypes()[0] ?? null;
            $definition = $columnType === null ? null : $this->findString($columnType);

            // The key of an item is its alias, and Yii looks for one in the definition only without it
            return $definition === null || is_string($constantArrays[0]->getKeyTypes()[0]->getValue())
                ? $definition
                : $this->stripAlias($definition);
        }

        $columns = $this->findString($columnsType);
        $definition = $columns === null ? null : $this->splitColumns($columns)[0] ?? null;

        return $definition === null ? null : $this->stripAlias($definition);
    }

    /**
     * Splits the columns the way `Query::normalizeSelect()` splits a string, also by the commas inside a function.
     *
     * @return list<string>
     */
    private function splitColumns(string $columns): array
    {
        $definitions = preg_split(self::COLUMN_SEPARATOR_PATTERN, trim($columns), -1, PREG_SPLIT_NO_EMPTY);

        return $definitions === false ? [] : $definitions;
    }

    private function stripAlias(string $definition): string
    {
        return preg_match(self::ALIASED_COLUMN_PATTERN, $definition, $matches) === 1 ? $matches[1] : $definition;
    }

    private function findString(Type $type): ?string
    {
        $strings = $type->getConstantStrings();

        return count($strings) === 1 && $type->isString()->yes() ? $strings[0]->getValue() : null;
    }
}
