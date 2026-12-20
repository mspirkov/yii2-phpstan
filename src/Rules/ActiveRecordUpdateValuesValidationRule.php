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
 * Reports unknown attributes and mistyped values in the values of `updateAll()` and `updateAllCounters()`.
 *
 * @implements Rule<StaticCall>
 *
 * @internal
 */
final class ActiveRecordUpdateValuesValidationRule implements Rule
{
    /**
     * The name of the values parameter of each method, which the messages refer to them by.
     *
     * @var array<string, string>
     */
    private const VALUE_ARG_LABELS = [
        'updateall' => 'attributes',
        'updateallcounters' => 'counters',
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
        $valueArgLabel = self::VALUE_ARG_LABELS[$methodName] ?? null;
        if ($valueArgLabel === null) {
            return [];
        }

        if (!isset($node->args[0]) || !$node->args[0] instanceof Arg) {
            return [];
        }

        $values = $node->args[0]->value;
        if (!$values instanceof Array_) {
            return [];
        }

        $className = $scope->resolveName($node->class);
        if (!$this->expressionTypeAnalyzer->isClassNameOf($className, BaseActiveRecord::class)) {
            return [];
        }

        // Unlike in a condition, an array value isn't a list of alternatives but the value itself
        return $this->activeRecordAttributeArrayAnalyzer->validateAttributeValues(
            $values,
            $this->reflectionProvider->getClass($className),
            $scope,
            $node->name->name . "() {$valueArgLabel}",
            false,
            Identifiers::ACTIVE_RECORD_UPDATE_VALUES_VALIDATION
        );
    }
}
