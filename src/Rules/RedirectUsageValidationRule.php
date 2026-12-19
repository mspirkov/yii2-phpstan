<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\ControllerActionAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\YiiAppAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use MSpirkov\Yii2\PHPStan\Visitors\NextStatementVisitor;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use yii\base\Action;
use yii\base\ActionFilter;
use yii\base\Controller;
use yii\base\Module;
use yii\web\Controller as WebController;
use yii\web\Response;

/**
 * Reports a redirect whose result is dropped while the code goes on: `redirect()`, `goHome()`, `goBack()` or
 * `refresh()` of a web controller, or `redirect()` or `refresh()` of a web response. These methods only set up the
 * response: an action keeps running after them, and `beforeAction()` lets the action run unless it returns `false`.
 * Checks the actions (action methods of a controller and `run()` of an action class) and the methods that run before
 * them (`beforeAction()` of a controller, a module or an action filter and `beforeRun()` of an action class).
 *
 * @implements Rule<Expression>
 */
final class RedirectUsageValidationRule implements Rule
{
    /** The methods that set up the redirect response, in lowercase, with the classes they come from */
    private const REDIRECT_METHODS = [
        'redirect' => [WebController::class, Response::class],
        'gohome' => [WebController::class],
        'goback' => [WebController::class],
        'refresh' => [WebController::class, Response::class],
    ];

    /** The methods that run before the action and cancel it by returning `false`, in lowercase, by their class */
    private const BEFORE_HOOKS = [
        Controller::class => 'beforeaction',
        Module::class => 'beforeaction',
        ActionFilter::class => 'beforeaction',
        Action::class => 'beforerun',
    ];

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ControllerActionAnalyzer $controllerActionAnalyzer;

    private YiiAppAnalyzer $yiiAppAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    public function __construct(
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ControllerActionAnalyzer $controllerActionAnalyzer,
        YiiAppAnalyzer $yiiAppAnalyzer,
        ExpressionValueResolver $expressionValueResolver
    ) {
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->controllerActionAnalyzer = $controllerActionAnalyzer;
        $this->yiiAppAnalyzer = $yiiAppAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
    }

    public function getNodeType(): string
    {
        return Expression::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        // `NextStatementVisitor` stores the next statement only in the statements of a method body, not of a closure
        if (!$node->hasAttribute(NextStatementVisitor::ATTRIBUTE)) {
            return [];
        }

        $redirectMethod = $this->findRedirect($node->expr, $scope);
        $methodName = $scope->getFunctionName();
        if ($redirectMethod === null || $methodName === null) {
            return [];
        }

        $classReflection = $scope->getClassReflection();
        $isBeforeHook = $this->isBeforeHook($methodName, $classReflection);
        if (!$isBeforeHook && !$this->isAction($methodName, $classReflection)) {
            return [];
        }

        /** @var Stmt|null $next */
        $next = $node->getAttribute(NextStatementVisitor::ATTRIBUTE);
        $message = $this->findProblem($redirectMethod, $isBeforeHook ? $methodName : null, $next, $scope);
        if ($message === null) {
            return [];
        }

        return [ErrorBuilder::build($message, Identifiers::REDIRECT_USAGE_VALIDATION, $node->getStartLine())];
    }

    private function isBeforeHook(string $methodName, ?ClassReflection $classReflection): bool
    {
        foreach (self::BEFORE_HOOKS as $className => $hookName) {
            if ($this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, $className)) {
                return strtolower($methodName) === $hookName;
            }
        }

        return false;
    }

    /**
     * Checks whether the method is an action: an action method of a controller or `run()` of an action class.
     */
    private function isAction(string $methodName, ?ClassReflection $classReflection): bool
    {
        if ($this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, Controller::class)) {
            return $this->controllerActionAnalyzer->isActionMethodName($methodName);
        }

        if (strtolower($methodName) !== 'run') {
            return false;
        }

        return $this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, Action::class);
    }

    /**
     * Returns the name of the redirect method that the expression of a statement calls, as written, or `null` when it
     * isn't such a call.
     */
    private function findRedirect(Expr $expr, Scope $scope): ?string
    {
        if (!$expr instanceof MethodCall || !$expr->name instanceof Identifier) {
            return null;
        }

        $redirectMethod = $expr->name->name;
        $classNames = self::REDIRECT_METHODS[strtolower($redirectMethod)] ?? null;
        if ($classNames === null) {
            return null;
        }

        $type = $scope->getType($expr->var);

        return $this->expressionTypeAnalyzer->isMethodOfAnyOf($type, $redirectMethod, $classNames) ? $redirectMethod : null;
    }

    /**
     * Returns the message about the redirect that the `$next` statement follows, or `null` when that statement ends the
     * action, or cancels it in a method that runs before it.
     */
    private function findProblem(string $redirectMethod, ?string $beforeHook, ?Stmt $next, Scope $scope): ?string
    {
        if ($beforeHook === null) {
            return $this->endsAction($next, $scope) ? null : sprintf(
                '%1$s() does not stop the action, so the code after it still runs. Return the result of %1$s() instead.',
                $redirectMethod
            );
        }

        return $this->cancelsAction($next, $scope) ? null : sprintf(
            '%1$s() does not cancel the action, so it still runs unless %2$s() returns false. '
                . 'Return false right after %1$s().',
            $redirectMethod,
            $beforeHook
        );
    }

    /**
     * Checks whether the action ends after the redirect, with the response that the redirect has set up.
     */
    private function endsAction(?Stmt $next, Scope $scope): bool
    {
        if ($next === null || $this->isApplicationEnd($next, $scope)) {
            return true;
        }

        if (!$next instanceof Return_) {
            return false;
        }

        return $next->expr === null || $this->expressionValueResolver->isNullExpression($next->expr);
    }

    /**
     * Checks whether the method that runs before the action cancels it after the redirect.
     */
    private function cancelsAction(?Stmt $next, Scope $scope): bool
    {
        // `Yii::$app->end()` exits, while the end of the method and an empty or `null` return are left to PHPStan,
        // which reports that they don't return a `bool`
        if ($this->endsAction($next, $scope)) {
            return true;
        }

        if (!$next instanceof Return_ || $next->expr === null) {
            return false;
        }

        return $this->expressionValueResolver->isFalseExpression($next->expr);
    }

    /**
     * Checks whether the statement calls `end()` of the application, e.g. `Yii::$app->end()` or `$this->module->end()`
     * in a controller of the application, which sends the response and exits.
     */
    private function isApplicationEnd(Stmt $statement, Scope $scope): bool
    {
        if (!$statement instanceof Expression || !$statement->expr instanceof MethodCall) {
            return false;
        }

        $call = $statement->expr;
        if (!$call->name instanceof Identifier || strtolower($call->name->name) !== 'end') {
            return false;
        }

        return $this->yiiAppAnalyzer->isPropertyFetch($call->var, $scope);
    }
}
