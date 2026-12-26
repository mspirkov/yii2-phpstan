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
 * Resolves the column that an `ActiveQuery` returns: the one it selects first, from the `select()` in the chain of
 * calls that builds it, or the one in an argument, e.g. of `max()`.
 *
 * @internal
 */
final class QueryColumnResolver
{
    private const METHOD_SELECT = 'select';

    /** `Query::normalizeSelect()` splits a string by commas, but not the items of an array */
    private const FIRST_COLUMN_OF_STRING_PATTERN = '/^\s*([a-z_]\w*)\s*(?:,|$)/iD';
    private const COLUMN_PATTERN = '/^([a-z_]\w*)$/iD';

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

        return preg_match($pattern, $strings[0]->getValue(), $matches) === 1 ? $matches[1] : null;
    }
}
