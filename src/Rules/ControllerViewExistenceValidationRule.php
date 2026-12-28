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
use yii\base\Controller;

/**
 * Reports views in `render()`, `renderPartial()` and `renderAjax()` of a controller that don't exist or whose alias
 * can't be resolved.
 *
 * @implements Rule<MethodCall>
 *
 * @internal
 */
final class ControllerViewExistenceValidationRule implements Rule
{
    /** @var list<string> */
    private const METHODS = ['render', 'renderpartial', 'renderajax'];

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
        if (!$node->name instanceof Identifier || !in_array(strtolower($node->name->name), self::METHODS, true)) {
            return [];
        }

        $controller = $this->expressionTypeAnalyzer->getSingleClassReflectionOf($node->var, $scope, Controller::class);
        if ($controller === null) {
            return [];
        }

        $view = $this->viewFileAnalyzer->getViewName($node, $scope);
        if ($view === null) {
            return [];
        }

        $problem = $this->viewFileAnalyzer->findControllerViewProblem($controller, $view, $scope->getFile());
        if ($problem === null) {
            return [];
        }

        return [
            ErrorFactory::create(
                $problem['message'],
                Identifiers::CONTROLLER_VIEW_EXISTENCE_VALIDATION,
                $node->getStartLine(),
                $problem['tip']
            ),
        ];
    }
}
