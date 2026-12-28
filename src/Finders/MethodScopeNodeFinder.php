<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Finders;

use MSpirkov\Yii2\PHPStan\Visitors\MethodScopeVisitor;
use PhpParser\Node;
use PhpParser\NodeTraverser;

/**
 * Finds the nodes that share the variables of a method body.
 *
 * @internal
 */
final class MethodScopeNodeFinder
{
    /**
     * Returns all nodes under the statements of a method, leaving out the bodies of the closures and classes declared
     * among them.
     *
     * @param array<Node> $stmts
     *
     * @return list<Node>
     */
    public function find(array $stmts): array
    {
        $visitor = new MethodScopeVisitor();
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($stmts);

        return $visitor->getNodes();
    }
}
