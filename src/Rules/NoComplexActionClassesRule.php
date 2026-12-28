<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\ActionComplexityAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\ErrorFactory;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use yii\base\Action;

/**
 * Reports `run()` of an `Action` class with more `if` statements, loops, `switch`, `match`, ternaries or `try/catch`
 * than the `actionComplexity` limits allow.
 *
 * @implements Rule<ClassMethod>
 *
 * @internal
 */
final class NoComplexActionClassesRule implements Rule
{
    private ActionComplexityAnalyzer $actionComplexityAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ActionComplexityAnalyzer $actionComplexityAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->actionComplexityAnalyzer = $actionComplexityAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$this->expressionTypeAnalyzer->isClassReflectionOf($scope->getClassReflection(), Action::class)) {
            return [];
        }

        if ($node->name->name !== 'run') {
            return [];
        }

        $errors = [];

        foreach ($this->actionComplexityAnalyzer->getExceededLimits($node) as $counterName => $violation) {
            $errors[] = ErrorFactory::create(
                sprintf(
                    'Action class contains too much business logic: %s is %d, allowed %d. '
                        . 'Move business logic to the service layer.',
                    $counterName,
                    $violation['actual'],
                    $violation['allowed']
                ),
                Identifiers::NO_COMPLEX_ACTION_CLASSES,
                $violation['line']
            );
        }

        return $errors;
    }
}
