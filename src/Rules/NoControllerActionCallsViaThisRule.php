<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\ControllerActionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use yii\base\Controller;

/**
 * Reports calls of a controller's action methods through `$this`, which bypass `Controller::runAction()` with its
 * `beforeAction()` and `afterAction()`.
 *
 * @implements Rule<MethodCall>
 *
 * @internal
 */
final class NoControllerActionCallsViaThisRule implements Rule
{
    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ControllerActionAnalyzer $controllerActionAnalyzer;

    public function __construct(
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ControllerActionAnalyzer $controllerActionAnalyzer
    ) {
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->controllerActionAnalyzer = $controllerActionAnalyzer;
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
        if (!$this->expressionTypeAnalyzer->isClassReflectionOf($scope->getClassReflection(), Controller::class)) {
            return [];
        }

        if (!$this->isThisCall($node)) {
            return [];
        }

        if (!$node->name instanceof Identifier) {
            return [];
        }

        $methodName = $node->name->name;
        if (!$this->controllerActionAnalyzer->isActionMethodName($methodName)) {
            return [];
        }

        return [
            ErrorBuilder::build(
                sprintf(
                    'Calling controller action %s() via $this is forbidden. Move shared logic to a service '
                        . 'or a private method, or perform a redirect.',
                    $methodName
                ),
                Identifiers::NO_CONTROLLER_ACTION_CALLS_VIA_THIS,
            ),
        ];
    }

    private function isThisCall(MethodCall $methodCall): bool
    {
        return $methodCall->var instanceof Variable && $methodCall->var->name === 'this';
    }
}
