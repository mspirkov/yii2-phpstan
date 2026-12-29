<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Finders;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\StaticVar;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\NodeFinder;

/**
 * Finds the variables of a function that have the same value wherever it uses them, since it assigns them only once,
 * e.g. `$db = Yii::$app->db`.
 *
 * @internal
 */
final class VariableValueFinder
{
    private const FUNCTION_EXTRACT = 'extract';

    private MethodScopeNodeFinder $methodScopeNodeFinder;

    public function __construct(MethodScopeNodeFinder $methodScopeNodeFinder)
    {
        $this->methodScopeNodeFinder = $methodScopeNodeFinder;
    }

    /**
     * Returns every use of such a variable with the expression assigned to it. An expression that has variables itself
     * is left out, since they may have other values by the time the variable is used.
     *
     * A call that takes the variable by reference isn't noticed, as the code alone doesn't tell that it does.
     *
     * @param array<string, Expr> $capturedValues the values of the variables that a closure captures, by their names
     *
     * @return list<array{variable: Variable, value: Expr}>
     */
    public function find(FunctionLike $function, array $capturedValues = []): array
    {
        $nodes = $this->methodScopeNodeFinder->find(array_merge($function->getParams(), $function->getStmts() ?? []));
        $values = [];
        foreach ($capturedValues as $name => $value) {
            $values[$name][] = $value;
        }

        $changedNames = $this->getCapturedNames($function, $capturedValues);
        $variables = [];
        foreach ($nodes as $node) {
            if ($this->canChangeAnyVariable($node)) {
                return [];
            }

            if ($node instanceof Variable && is_string($node->name)) {
                $variables[] = ['variable' => $node, 'name' => $node->name];
            }

            if ($node instanceof Assign && $node->var instanceof Variable && is_string($node->var->name)) {
                $values[$node->var->name][] = $node->expr;
            }

            $changedNames = array_merge($changedNames, $this->getVariableNames($this->getChangedNodes($node)));
        }

        $uses = [];
        foreach ($variables as ['variable' => $variable, 'name' => $name]) {
            $variableValues = $values[$name] ?? [];
            if (count($variableValues) !== 1 || in_array($name, $changedNames, true)) {
                continue;
            }

            if ($this->getVariableNames($variableValues) === []) {
                $uses[] = ['variable' => $variable, 'value' => $variableValues[0]];
            }
        }

        return $uses;
    }

    /**
     * Returns the names of the variables that a closure captures with values that aren't known.
     *
     * @param array<string, Expr> $capturedValues
     *
     * @return list<string>
     */
    private function getCapturedNames(FunctionLike $function, array $capturedValues): array
    {
        $variables = [];
        foreach ($function instanceof Closure ? $function->uses : [] as $use) {
            $variables[] = $use->var;
        }

        return array_values(array_diff($this->getVariableNames($variables), array_keys($capturedValues)));
    }

    /**
     * Whether the node may set a variable without naming it, e.g. in an included file.
     */
    private function canChangeAnyVariable(Node $node): bool
    {
        if ($node instanceof Eval_ || $node instanceof Include_) {
            return true;
        }

        if ($node instanceof Variable) {
            return !is_string($node->name);
        }

        return $node instanceof FuncCall
            && $node->name instanceof Name
            && $node->name->toLowerString() === self::FUNCTION_EXTRACT;
    }

    /**
     * Returns the nodes whose variables the node sets in any way other than a plain assignment, or makes references of.
     *
     * @return list<Node>
     */
    private function getChangedNodes(Node $node): array
    {
        if ($node instanceof AssignRef) {
            return [$node->var, $node->expr];
        }

        if ($node instanceof AssignOp || $node instanceof Param || $node instanceof StaticVar) {
            return [$node->var];
        }

        if ($node instanceof Global_ || $node instanceof List_) {
            return [$node];
        }

        if ($node instanceof ArrayItem) {
            return $node->byRef ? [$node->value] : [];
        }

        if ($node instanceof Catch_) {
            return $node->var === null ? [] : [$node->var];
        }

        if ($node instanceof Foreach_) {
            $targets = $node->keyVar === null ? [$node->valueVar] : [$node->keyVar, $node->valueVar];

            return $node->byRef ? array_merge($targets, [$node->expr]) : $targets;
        }

        $references = [];
        foreach ($node instanceof Closure ? $node->uses : [] as $use) {
            if ($use->byRef) {
                $references[] = $use->var;
            }
        }

        return $references;
    }

    /**
     * @param array<Node> $nodes
     *
     * @return list<string>
     */
    private function getVariableNames(array $nodes): array
    {
        $names = [];
        foreach ((new NodeFinder())->findInstanceOf($nodes, Variable::class) as $variable) {
            // A dynamic name leaves out the whole function
            if (is_string($variable->name)) {
                $names[] = $variable->name;
            }
        }

        return $names;
    }
}
