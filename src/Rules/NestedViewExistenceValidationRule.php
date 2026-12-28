<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ViewFileAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\ErrorFactory;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use yii\base\View;

/**
 * Reports a view that doesn't exist, or whose alias can't be resolved, in `View::render()` calls in view files.
 *
 * @implements Rule<MethodCall>
 *
 * @internal
 */
final class NestedViewExistenceValidationRule implements Rule
{
    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ViewFileAnalyzer $viewFileAnalyzer;

    public function __construct(
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ViewFileAnalyzer $viewFileAnalyzer
    ) {
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->viewFileAnalyzer = $viewFileAnalyzer;
    }

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier || strtolower($node->name->name) !== 'render') {
            return [];
        }

        if (!$this->viewFileAnalyzer->isViewFile($scope->getFile())) {
            return [];
        }

        if (!$this->expressionTypeAnalyzer->isObjectOf($node->var, $scope, View::class)) {
            return [];
        }

        $view = $this->viewFileAnalyzer->getViewName($node, $scope);
        if ($view === null) {
            return [];
        }

        // A relative view is resolved against this file unless a context in the third argument gives its view path
        $viewFile = isset($node->getArgs()[2]) ? null : $scope->getFile();
        $problem = $this->viewFileAnalyzer->findRenderedViewProblem($viewFile, $view, $scope->getFile());
        if ($problem === null) {
            return [];
        }

        return [
            ErrorFactory::create(
                $problem['message'],
                Identifiers::NESTED_VIEW_EXISTENCE_VALIDATION,
                $node->getStartLine(),
                $problem['tip']
            ),
        ];
    }
}
