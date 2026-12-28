<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\ControllerActionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\ErrorFactory;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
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

    private ExpressionValueResolver $expressionValueResolver;

    private ControllerActionAnalyzer $controllerActionAnalyzer;

    public function __construct(
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        ControllerActionAnalyzer $controllerActionAnalyzer
    ) {
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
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

        if (!$this->expressionValueResolver->isThisExpression($node->var)) {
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
            ErrorFactory::create(
                sprintf(
                    'Calling controller action %s() via $this is forbidden. Move shared logic to a service '
                        . 'or a private method, or perform a redirect.',
                    $methodName
                ),
                Identifiers::NO_CONTROLLER_ACTION_CALLS_VIA_THIS,
            ),
        ];
    }
}
