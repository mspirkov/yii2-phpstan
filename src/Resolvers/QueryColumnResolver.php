<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\QueryAnalyzer;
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

    /** `Query::normalizeSelect()` splits a string by commas, but not the items of an array */
    private const FIRST_COLUMN_OF_STRING_PATTERN = '/^\s*([a-z_]\w*)\s*(?:,|$)/iD';
    private const COLUMN_PATTERN = '/^([a-z_]\w*)$/iD';
    private const TABLE_COLUMN_PATTERN = '/^\w+\.([a-z_]\w*)$/iD';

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

    private QueryAnalyzer $queryAnalyzer;

    public function __construct(QueryAnalyzer $queryAnalyzer)
    {
        $this->queryAnalyzer = $queryAnalyzer;
    }

    /**
     * Returns the name of the column, or `null` when the chain doesn't tell it or selects anything but a plain column
     * name, e.g. `MAX(id)` or `post.id`.
     */
    public function resolveFirstColumn(Expr $query, Scope $scope): ?string
    {
        while ($query instanceof MethodCall && $query->name instanceof Identifier) {
            $methodName = $query->name->toLowerString();

            // A query class may change the selected columns in its own methods
            if (!$this->queryAnalyzer->isYiiMethod($scope->getType($query->var), $methodName, $scope)) {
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
     * Returns the name of the column in the argument, or `null` when it's missing, unknown or anything but a plain
     * column name.
     */
    public function resolveArgument(?Arg $arg, Scope $scope): ?string
    {
        if ($arg === null || $arg->unpack) {
            return null;
        }

        return $this->findColumnName($scope->getType($arg->value), self::COLUMN_PATTERN);
    }

    /**
     * Returns the columns of the `select()` call by their keys in a row, with `null` for anything but a plain column
     * name of the model's table, e.g. `MAX(id)` or `author.id`. Empty when the call selects all columns, and `null`
     * when the keys are unknown.
     *
     * @return array<string, string|null>|null
     */
    public function resolveSelectedColumns(MethodCall $select, Scope $scope): ?array
    {
        $arg = $select->getArgs()[0] ?? null;
        if ($arg === null || $arg->unpack || $arg->name !== null) {
            return null;
        }

        $columnsType = $scope->getType($arg->value);
        $strings = $columnsType->getConstantStrings();
        if (count($strings) === 1 && $columnsType->isString()->yes()) {
            $columns = trim($strings[0]->getValue());
            $definitions = preg_split(self::COLUMN_SEPARATOR_PATTERN, $columns, -1, PREG_SPLIT_NO_EMPTY);

            return $definitions === false ? null : $this->resolveDefinitions($definitions);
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
            $valueStrings = $valueTypes[$i]->getConstantStrings();
            $isSingleString = count($valueStrings) === 1 && $valueTypes[$i]->isString()->yes();
            $definitions[$keyType->getValue()] = $isSingleString ? $valueStrings[0]->getValue() : null;
        }

        return $this->resolveDefinitions($definitions);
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
                $columns[$alias] = $definition === null ? null : $this->matchColumnName($definition, self::COLUMN_PATTERN);

                continue;
            }

            // The key of an expression without an alias depends on the driver
            if ($definition === null) {
                return null;
            }

            if (preg_match(self::ALIASED_COLUMN_PATTERN, $definition, $matches) === 1) {
                $columns[$matches[2]] = $this->matchColumnName($matches[1], self::COLUMN_PATTERN);

                continue;
            }

            $column = $this->matchColumnName($definition, self::COLUMN_PATTERN);
            $key = $column ?? $this->matchColumnName($definition, self::TABLE_COLUMN_PATTERN);
            if ($key === null) {
                return null;
            }

            $columns[$key] = $column;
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

            return $columnType === null ? null : $this->findColumnName($columnType, self::COLUMN_PATTERN);
        }

        return $this->findColumnName($columnsType, self::FIRST_COLUMN_OF_STRING_PATTERN);
    }

    private function findColumnName(Type $type, string $pattern): ?string
    {
        $strings = $type->getConstantStrings();
        if (count($strings) !== 1 || !$type->isString()->yes()) {
            return null;
        }

        return $this->matchColumnName($strings[0]->getValue(), $pattern);
    }

    private function matchColumnName(string $definition, string $pattern): ?string
    {
        return preg_match($pattern, $definition, $matches) === 1 ? $matches[1] : null;
    }
}
