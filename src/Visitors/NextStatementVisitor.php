<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Visitors;

use MSpirkov\Yii2\PHPStan\Finders\NextStatementFinder;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Node\Stmt\ClassMethod;

/**
 * Stores in each statement of a method body the statement that runs after it, or `null` when the method returns after
 * it, so that a rule on a statement can follow the control flow with the scope of that statement. Runs as a visitor of
 * the parser of the analysed files.
 *
 * @internal
 */
final class NextStatementVisitor extends NodeVisitorAbstract
{
    public const ATTRIBUTE = 'mspirkovYii2NextStatement';

    private NextStatementFinder $nextStatementFinder;

    public function __construct(NextStatementFinder $nextStatementFinder)
    {
        $this->nextStatementFinder = $nextStatementFinder;
    }

    public function enterNode(Node $node): ?int
    {
        if (!$node instanceof ClassMethod || $node->stmts === null) {
            return null;
        }

        foreach ($this->nextStatementFinder->find($node->stmts) as ['statement' => $statement, 'next' => $next]) {
            $statement->setAttribute(self::ATTRIBUTE, $next);
        }

        return null;
    }
}
