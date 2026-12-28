<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Visitors;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Collects the nodes that share the variables of a method body.
 *
 * @internal
 */
final class MethodScopeVisitor extends NodeVisitorAbstract
{
    /** @var list<Node> */
    private array $nodes = [];

    /**
     * @return list<Node>
     */
    public function getNodes(): array
    {
        return $this->nodes;
    }

    public function enterNode(Node $node): ?int
    {
        $this->nodes[] = $node;

        // A closure shares only the variables in its `use`
        if ($node instanceof Closure) {
            foreach ($node->uses as $use) {
                $this->nodes[] = $use->var;
            }
        }

        // An arrow function reads the variables of the method directly
        if ($node instanceof ArrowFunction) {
            return null;
        }

        return $node instanceof FunctionLike || $node instanceof ClassLike
            ? NodeVisitor::DONT_TRAVERSE_CHILDREN
            : null;
    }
}
