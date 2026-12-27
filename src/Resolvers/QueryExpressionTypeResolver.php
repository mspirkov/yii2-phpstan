<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\DbConnectionAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\TypeFactory;
use PHPStan\Analyser\Scope;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Resolves the type in which a query returns an SQL expression: a column of the model's table or a call of a standard
 * function, e.g. `MAX(id)` or `COALESCE(SUM(views), 0)`.
 *
 * `declaredType` of a resolved expression is the type of its values as a model would declare it for an attribute, and
 * `valueType` the one in which the connection returns them, both without `NULL` and `null` when unknown.
 *
 * @internal
 *
 * @phpstan-import-type DbConnection from DbConnectionAnalyzer
 *
 * @phpstan-type QueryContext array{
 *     queryType: Type,
 *     connection: DbConnection,
 *     isGrouped: bool,
 *     canHaveForeignRows: bool,
 * }
 * @phpstan-type ResolvedExpression array{declaredType: Type|null, valueType: Type|null, isNullable: bool}
 */
final class QueryExpressionTypeResolver
{
    /** A column, which may be quoted as `[[column]]` or with backticks */
    private const COLUMN_PATTERN = '/^(?:\[\[|`)?([a-z_\x80-\xff][\w\x80-\xff]*)(?:\]\]|`)?$/iD';

    private const INTEGER_PATTERN = '/^-?\d{1,9}$/D';
    private const STRING_PATTERN = '/^' . self::STRING . '$/Ds';

    private const STRING = '\'(?:[^\'\\\\]|\\\\.)*+\'';
    private const QUOTED = self::STRING . '|"(?:[^"\\\\]|\\\\.)*+"|`[^`]*+`';

    /** A call that takes up the whole expression, so neither `COUNT(a) + COUNT(b)` nor `SUM(a) OVER (...)` */
    private const CALL_PATTERN = '/^(\w+)\s*\((?<args>(?:[^()\'"`]++|' . self::QUOTED . '|\((?&args)\))*+)\)$/Ds';

    /** An argument with the commas inside its quotes and parentheses */
    private const ARG_PATTERN = '/(?:[^(),\'"`]++|' . self::QUOTED
        . '|(?<group>\((?:[^()\'"`]++|' . self::QUOTED . '|(?&group))*+\)))++/s';

    private const DISTINCT_PATTERN = '/^(?:all|distinct)\s+/i';
    private const CONCAT_OPTIONS_PATTERN = '/\s+(?:order\s+by|separator)\s.*$/is';

    private const FUNCTION_ABS = 'abs';
    private const FUNCTION_AVG = 'avg';
    private const FUNCTION_CEIL = 'ceil';
    private const FUNCTION_CEILING = 'ceiling';
    private const FUNCTION_COALESCE = 'coalesce';
    private const FUNCTION_CONCAT_WS = 'concat_ws';
    private const FUNCTION_COUNT = 'count';
    private const FUNCTION_FLOOR = 'floor';
    private const FUNCTION_GREATEST = 'greatest';
    private const FUNCTION_GROUP_CONCAT = 'group_concat';
    private const FUNCTION_IF = 'if';
    private const FUNCTION_IFNULL = 'ifnull';
    private const FUNCTION_LEAST = 'least';
    private const FUNCTION_MAX = 'max';
    private const FUNCTION_MIN = 'min';
    private const FUNCTION_ROUND = 'round';
    private const FUNCTION_STRING_AGG = 'string_agg';
    private const FUNCTION_SUBSTRING = 'substring';
    private const FUNCTION_SUM = 'sum';

    /** @var list<string> the functions that return an integer, or `NULL` only for `NULL` in an argument */
    private const INTEGER_FUNCTIONS = [
        'ascii',
        'bit_length',
        'char_length',
        'character_length',
        'instr',
        'length',
        'locate',
        'octet_length',
        'strpos',
    ];

    /** @var list<string> the functions that return an integer, or `NULL` also for other arguments, e.g. a zero date */
    private const NULLABLE_INTEGER_FUNCTIONS = [
        'datediff',
        'day',
        'dayofmonth',
        'dayofweek',
        'dayofyear',
        'hour',
        'minute',
        'month',
        'quarter',
        'second',
        'timestampdiff',
        'week',
        'weekday',
        'year',
    ];

    /** @var list<string> the functions that return a string, or `NULL` only for `NULL` in an argument */
    private const STRING_FUNCTIONS = [
        'concat',
        'curdate',
        'curtime',
        'hex',
        'lcase',
        'left',
        'lower',
        'ltrim',
        'md5',
        'now',
        'replace',
        'reverse',
        'right',
        'rtrim',
        'sha1',
        'substr',
        'trim',
        'ucase',
        'upper',
        'uuid',
    ];

    /** @var list<string> the functions that return a string, or `NULL` also for other arguments */
    private const NULLABLE_STRING_FUNCTIONS = [
        'date',
        'date_format',
        'from_unixtime',
        'last_day',
        'lpad',
        'rpad',
        'time',
        'to_char',
    ];

    private QueryAttributeTypeResolver $queryAttributeTypeResolver;

    public function __construct(QueryAttributeTypeResolver $queryAttributeTypeResolver)
    {
        $this->queryAttributeTypeResolver = $queryAttributeTypeResolver;
    }

    /**
     * @param string|null $expression `null` for an unknown expression
     * @param QueryContext $context
     *
     * @return ResolvedExpression
     */
    public function resolve(?string $expression, array $context, Scope $scope): array
    {
        if ($expression === null) {
            return $this->createUnknown($context);
        }

        if (preg_match(self::COLUMN_PATTERN, $expression, $matches) === 1) {
            return $this->resolveColumn($matches[1], $context, $scope);
        }

        if (preg_match(self::CALL_PATTERN, $expression, $matches) !== 1) {
            return $this->createUnknown($context);
        }

        preg_match_all(self::ARG_PATTERN, $matches['args'], $argMatches);

        return $this->resolveCall(strtolower($matches[1]), array_map('trim', $argMatches[0]), $context, $scope);
    }

    /**
     * @param QueryContext $context
     *
     * @return ResolvedExpression
     */
    private function resolveColumn(string $column, array $context, Scope $scope): array
    {
        $type = $this->queryAttributeTypeResolver->findAttributeType($context['queryType'], $column, $scope);
        if ($type === null) {
            return $this->createUnknown($context);
        }

        return $this->create(
            TypeCombinator::removeNull($type),
            $context['canHaveForeignRows'] || !$type->isNull()->no(),
            $context
        );
    }

    /**
     * @param list<string> $args
     * @param QueryContext $context
     *
     * @return ResolvedExpression
     */
    private function resolveCall(string $function, array $args, array $context, Scope $scope): array
    {
        switch ($function) {
            case self::FUNCTION_COUNT:
                return $this->create(TypeFactory::createNonNegativeInteger(), false, $context);
            case self::FUNCTION_AVG:
            case self::FUNCTION_MAX:
            case self::FUNCTION_MIN:
            case self::FUNCTION_SUM:
                return $this->resolveAggregate($function, $args, $context, $scope);
            case self::FUNCTION_GROUP_CONCAT:
            case self::FUNCTION_STRING_AGG:
                $args = preg_replace([self::DISTINCT_PATTERN, self::CONCAT_OPTIONS_PATTERN], '', $args);
                $isNullable = !$context['isGrouped'] || $this->hasNullable($this->resolveArgs($args, $context, $scope));

                return $this->create(new StringType(), $isNullable, $context);
            case self::FUNCTION_CONCAT_WS:
                // Skips `NULL` in any argument but the separator
                $separator = $this->resolveArgs(array_slice($args, 0, 1), $context, $scope);

                return $this->create(new StringType(), $this->hasNullable($separator), $context);
            case self::FUNCTION_COALESCE:
            case self::FUNCTION_IFNULL:
                $values = $this->resolveArgs($args, $context, $scope);

                return $this->combine($values, !in_array(false, array_column($values, 'isNullable'), true), $context);
            case self::FUNCTION_GREATEST:
            case self::FUNCTION_LEAST:
                $values = $this->resolveArgs($args, $context, $scope);

                return $this->combine($values, $this->hasNullable($values), $context);
            case self::FUNCTION_IF:
                // The first argument is the condition
                $values = $this->resolveArgs(array_slice($args, 1), $context, $scope);

                return $this->combine($values, $this->hasNullable($values), $context);
            case self::FUNCTION_CEIL:
            case self::FUNCTION_CEILING:
            case self::FUNCTION_FLOOR:
            case self::FUNCTION_ROUND:
                return $this->resolveRounding($function, $this->resolveArgs($args, $context, $scope), $context);
            case self::FUNCTION_SUBSTRING:
                $values = $this->resolveArgs($args, $context, $scope);

                // `SUBSTRING(a, 'pattern')` of PostgreSQL returns `NULL` when nothing matches the pattern
                $hasPosition = $this->areAllDeclared(
                    array_slice($values, 1, 1),
                    static fn(Type $type): TrinaryLogic => $type->isInteger()
                );

                return $this->create(new StringType(), !$hasPosition || $this->hasNullable($values), $context);
            case self::FUNCTION_ABS:
                $values = $this->resolveArgs($args, $context, $scope);

                return $this->create(
                    $this->areAllDeclared($values, static fn(Type $type): TrinaryLogic => $type->isInteger())
                        ? new IntegerType()
                        : null,
                    $this->hasNullable($values),
                    $context
                );
        }

        if (in_array($function, self::NULLABLE_INTEGER_FUNCTIONS, true)) {
            return $this->create(new IntegerType(), true, $context);
        }

        if (in_array($function, self::NULLABLE_STRING_FUNCTIONS, true)) {
            return $this->create(new StringType(), true, $context);
        }

        $isNullable = $this->hasNullable($this->resolveArgs($args, $context, $scope));
        if (in_array($function, self::INTEGER_FUNCTIONS, true)) {
            return $this->create(TypeFactory::createNonNegativeInteger(), $isNullable, $context);
        }

        return in_array($function, self::STRING_FUNCTIONS, true)
            ? $this->create(new StringType(), $isNullable, $context)
            : $this->createUnknown($context);
    }

    /**
     * @param list<string> $args
     * @param QueryContext $context
     *
     * @return ResolvedExpression
     */
    private function resolveAggregate(string $function, array $args, array $context, Scope $scope): array
    {
        // `MAX(a, b)` of SQLite isn't an aggregate
        if (count($args) !== 1) {
            return $this->createUnknown($context);
        }

        $value = $this->resolveArg((string) preg_replace(self::DISTINCT_PATTERN, '', $args[0]), $context, $scope);

        // Without `GROUP BY`, an aggregate returns `NULL` when there are no rows, while a group always has one
        $value['isNullable'] = $value['isNullable'] || !$context['isGrouped'];
        if ($function === self::FUNCTION_MAX || $function === self::FUNCTION_MIN) {
            return $value;
        }

        $connection = $context['connection'];
        $value['valueType'] = $function === self::FUNCTION_SUM
            ? $this->queryAttributeTypeResolver->resolveSumType($value['declaredType'], $connection)
            : $this->queryAttributeTypeResolver->resolveAverageType($value['declaredType'], $connection);
        $value['declaredType'] = null;

        return $value;
    }

    /**
     * Resolves a function that rounds the first value, whose type depends on the driver.
     *
     * @param list<ResolvedExpression> $values
     * @param QueryContext $context
     *
     * @return ResolvedExpression
     */
    private function resolveRounding(string $function, array $values, array $context): array
    {
        $isNullable = $this->hasNullable($values);
        if ($values === []) {
            return $this->createUnknown($context);
        }

        $value = $values[0];
        $isInteger = $this->areAllDeclared([$value], static fn(Type $type): TrinaryLogic => $type->isInteger());
        $isKnown = $value['valueType'] !== null || $this->areAllDeclared(
            [$value],
            static fn(Type $type): TrinaryLogic => $type->isFloat()
        );

        if ($context['connection']['areIntegersNative']->no()) {
            $type = $this->isExactNumber($value['valueType']) ? TypeFactory::createNumericString() : new StringType();
        } elseif ($isKnown && $context['connection']['driverName'] === DbConnectionAnalyzer::DRIVER_MYSQL) {
            // Rounds an integer to an integer
            if ($isInteger) {
                return $this->create(new IntegerType(), $isNullable, $context);
            }

            $type = $this->resolveMysqlRoundingType($function, $value['valueType']);
        } elseif ($isKnown && $context['connection']['driverName'] === DbConnectionAnalyzer::DRIVER_PGSQL) {
            $type = $this->resolvePgsqlRoundingType($isInteger, count($values) > 1, $value['valueType'], $context);
        } else {
            return $this->createUnknown($context, $isNullable);
        }

        return ['declaredType' => null, 'valueType' => $type, 'isNullable' => $isNullable];
    }

    /**
     * MySQL rounds a decimal to a decimal, or with `CEIL()` and `FLOOR()` to an integer if it fits, and a float or a
     * text to a float.
     */
    private function resolveMysqlRoundingType(string $function, ?Type $valueType): Type
    {
        $types = [TypeFactory::createNumericString()];
        if ($function !== self::FUNCTION_ROUND) {
            $types[] = new IntegerType();
        }

        if (!$this->isExactNumber($valueType)) {
            $types[] = new FloatType();
        }

        return TypeCombinator::union(...$types);
    }

    /**
     * PostgreSQL rounds an integer to a float, a decimal to a decimal and, with a number of digits, any value to a
     * decimal.
     *
     * @param QueryContext $context
     */
    private function resolvePgsqlRoundingType(
        bool $isInteger,
        bool $hasDigits,
        ?Type $valueType,
        array $context
    ): Type {
        // Only a value that doesn't come from integers may be `NaN`
        $isExactNumber = $this->isExactNumber($valueType);
        $decimalType = $isExactNumber
            ? TypeFactory::createNumericString()
            : new StringType();

        // An aggregate of integers that is never an integer, e.g. `AVG(id)`, is a decimal
        $isDecimal = $isExactNumber && $valueType !== null && $valueType->isString()->yes();
        if ($hasDigits || $isDecimal) {
            return $decimalType;
        }

        $areFloatsNative = $context['connection']['areFloatsNative'];
        if ($areFloatsNative->no()) {
            return $decimalType;
        }

        return $isInteger && $areFloatsNative->yes()
            ? new FloatType()
            : TypeCombinator::union(new FloatType(), $decimalType);
    }

    /**
     * Whether the connection returns the value as an integer or a decimal made of integers, never as a float.
     */
    private function isExactNumber(?Type $valueType): bool
    {
        $exactType = TypeCombinator::union(new IntegerType(), TypeFactory::createNumericString());

        return $valueType !== null && $exactType->isSuperTypeOf($valueType)->yes();
    }

    /**
     * @param array<string> $args
     * @param QueryContext $context
     *
     * @return list<ResolvedExpression>
     */
    private function resolveArgs(array $args, array $context, Scope $scope): array
    {
        $values = [];
        foreach ($args as $arg) {
            $values[] = $this->resolveArg($arg, $context, $scope);
        }

        return $values;
    }

    /**
     * Resolves an argument, which unlike a selected column may also be a literal.
     *
     * @param QueryContext $context
     *
     * @return ResolvedExpression
     */
    private function resolveArg(string $arg, array $context, Scope $scope): array
    {
        if (preg_match(self::INTEGER_PATTERN, $arg) === 1) {
            return $this->create(new ConstantIntegerType((int) $arg), false, $context);
        }

        if (preg_match(self::STRING_PATTERN, $arg) === 1) {
            return $this->create(new StringType(), false, $context);
        }

        return $this->resolve($arg, $context, $scope);
    }

    /**
     * Resolves a function that returns one of the values.
     *
     * @param list<ResolvedExpression> $values
     * @param QueryContext $context
     *
     * @return ResolvedExpression
     */
    private function combine(array $values, bool $isNullable, array $context): array
    {
        $areIntegers = $this->areAllDeclared($values, static fn(Type $type): TrinaryLogic => $type->isInteger());
        $areStrings = $this->areAllDeclared($values, static fn(Type $type): TrinaryLogic => $type->isString());
        $declaredTypes = array_filter(array_column($values, 'declaredType'));
        if ($areIntegers || $areStrings) {
            return $this->create(TypeCombinator::union(...$declaredTypes), $isNullable, $context);
        }

        // Tells `SUM(COALESCE(price, 0))` that the values are numbers or strings, even when they differ in type
        $declaredType = count($declaredTypes) === count($values) && $values !== []
            ? TypeCombinator::union(...$declaredTypes)
            : null;

        return [
            'declaredType' => $declaredType,
            'valueType' => $this->combineValueTypes($values, $context),
            'isNullable' => $isNullable,
        ];
    }

    /**
     * Returns the type in which the connection returns one of the values of different types, or `null` when it's unknown.
     *
     * @param list<ResolvedExpression> $values
     * @param QueryContext $context
     */
    private function combineValueTypes(array $values, array $context): ?Type
    {
        $valueTypes = array_filter(array_column($values, 'valueType'));
        if ($valueTypes === [] || count($valueTypes) !== count($values)) {
            return $this->createUnknown($context)['valueType'];
        }

        // An integer becomes a decimal when another value is one, e.g. `0` in `COALESCE(AVG(id), 0)`
        $stringTypes = array_filter($valueTypes, static fn(Type $type): bool => $type->isString()->yes());
        if ($stringTypes !== [] && $this->isExactNumber(TypeCombinator::union(...$valueTypes))) {
            return TypeFactory::createNumericString();
        }

        // MySQL converts a number to a string when another value is a string
        foreach (array_filter(array_column($values, 'declaredType')) as $declaredType) {
            if ($declaredType->isString()->yes()) {
                $valueTypes[] = new StringType();
            }
        }

        return TypeCombinator::union(...$valueTypes);
    }

    /**
     * @param list<ResolvedExpression> $values
     * @param callable(Type): TrinaryLogic $check
     */
    private function areAllDeclared(array $values, callable $check): bool
    {
        foreach ($values as $value) {
            if ($value['declaredType'] === null || !$check($value['declaredType'])->yes()) {
                return false;
            }
        }

        return $values !== [];
    }

    /**
     * @param list<ResolvedExpression> $values
     */
    private function hasNullable(array $values): bool
    {
        return in_array(true, array_column($values, 'isNullable'), true);
    }

    /**
     * @param QueryContext $context
     *
     * @return ResolvedExpression
     */
    private function create(?Type $declaredType, bool $isNullable, array $context): array
    {
        return [
            'declaredType' => $declaredType,
            'valueType' => $this->queryAttributeTypeResolver->resolveValueType(
                $declaredType,
                $context['connection']['areIntegersNative']
            ),
            'isNullable' => $isNullable,
        ];
    }

    /**
     * @param QueryContext $context
     *
     * @return ResolvedExpression
     */
    private function createUnknown(array $context, bool $isNullable = true): array
    {
        return $this->create(null, $isNullable, $context);
    }
}
