<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Visitors;

use MSpirkov\Yii2\PHPStan\Finders\VariableValueFinder;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\FunctionLike;
use PhpParser\NodeVisitorAbstract;

/**
 * Stores in each use of a variable that a function assigns only once the expression assigned to it, so that an
 * extension that needs more than the type of the variable can read the expression. Runs as a visitor of the parser of
 * the analysed files.
 *
 * @internal
 */
final class VariableValueVisitor extends NodeVisitorAbstract
{
    public const ATTRIBUTE = 'mspirkovYii2VariableValue';

    private VariableValueFinder $variableValueFinder;

    public function __construct(VariableValueFinder $variableValueFinder)
    {
        $this->variableValueFinder = $variableValueFinder;
    }

    public function enterNode(Node $node): ?int
    {
        // An arrow function has the variables of the function around it, which is visited first
        if (!$node instanceof FunctionLike || $node instanceof ArrowFunction) {
            return null;
        }

        $capturedValues = $node instanceof Closure ? $this->getCapturedValues($node) : [];
        foreach ($this->variableValueFinder->find($node, $capturedValues) as ['variable' => $variable, 'value' => $value]) {
            $variable->setAttribute(self::ATTRIBUTE, $value);
        }

        return null;
    }

    /**
     * Returns the values that the function around the closure, which is visited first, has stored in its `use`.
     *
     * @return array<string, Expr>
     */
    private function getCapturedValues(Closure $closure): array
    {
        $values = [];
        foreach ($closure->uses as $use) {
            $value = $use->var->getAttribute(self::ATTRIBUTE);
            if ($value instanceof Expr && is_string($use->var->name)) {
                $values[$use->var->name] = $value;
            }
        }

        return $values;
    }
}
