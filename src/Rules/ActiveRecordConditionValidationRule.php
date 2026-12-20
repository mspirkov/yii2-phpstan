<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordAttributeArrayAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use yii\db\BaseActiveRecord;

/**
 * Reports unknown attributes and mistyped values in the hash conditions of `findOne()`, `findAll()`, `deleteAll()`,
 * `updateAll()` and `updateAllCounters()`.
 *
 * @implements Rule<StaticCall>
 *
 * @internal
 */
final class ActiveRecordConditionValidationRule implements Rule
{
    /** @var array<string, int> */
    private const CONDITION_ARG_INDEXES = [
        'deleteall' => 0,
        'findall' => 0,
        'findone' => 0,
        'updateall' => 1,
        'updateallcounters' => 1,
    ];

    private ActiveRecordAttributeArrayAnalyzer $activeRecordAttributeArrayAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ReflectionProvider $reflectionProvider;

    public function __construct(
        ActiveRecordAttributeArrayAnalyzer $activeRecordAttributeArrayAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ReflectionProvider $reflectionProvider
    ) {
        $this->activeRecordAttributeArrayAnalyzer = $activeRecordAttributeArrayAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->reflectionProvider = $reflectionProvider;
    }

    public function getNodeType(): string
    {
        return StaticCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->class instanceof Name || !$node->name instanceof Identifier) {
            return [];
        }

        $methodName = strtolower($node->name->name);
        $argIndex = self::CONDITION_ARG_INDEXES[$methodName] ?? null;
        if ($argIndex === null || !isset($node->args[$argIndex]) || !$node->args[$argIndex] instanceof Arg) {
            return [];
        }

        // Only an array literal is read as attribute-value pairs. A scalar is a primary key value or raw SQL.
        $condition = $node->args[$argIndex]->value;
        if (!$condition instanceof Array_) {
            return [];
        }

        $className = $scope->resolveName($node->class);
        if (!$this->expressionTypeAnalyzer->isClassNameOf($className, BaseActiveRecord::class)) {
            return [];
        }

        // An array value in a hash condition is an `IN` list, so its items are checked against the attribute
        return $this->activeRecordAttributeArrayAnalyzer->validateAttributeValues(
            $condition,
            $this->reflectionProvider->getClass($className),
            $scope,
            $node->name->name . '() condition',
            true,
            Identifiers::ACTIVE_RECORD_CONDITION_VALIDATION
        );
    }
}
