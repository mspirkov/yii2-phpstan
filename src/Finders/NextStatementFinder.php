<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Finders;

use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Nop;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\While_;

/**
 * Finds the statement that runs after each statement of a function body. The end of a block leads to the code after
 * its statement, the end of a loop body back to the loop, and `break` and `continue` to where they jump.
 *
 * @internal
 */
final class NextStatementFinder
{
    /**
     * Returns every statement of the body, nested ones included, with the statement that runs after it, or `null` when
     * the function returns after it. Nested functions and classes are left out.
     *
     * @param array<Stmt> $stmts
     *
     * @return list<array{statement: Stmt, next: Stmt|null}>
     */
    public function find(array $stmts): array
    {
        return $this->findInList($stmts, null, []);
    }

    /**
     * @param array<Stmt> $stmts
     * @param Stmt|null $after The statement that runs once the list completes
     * @param list<array{break: Stmt|null, continue: Stmt|null}> $jumpTargets Where `break` and `continue` lead in the
     * enclosing loops and `switch` statements, the innermost one last
     *
     * @return list<array{statement: Stmt, next: Stmt|null}>
     */
    private function findInList(array $stmts, ?Stmt $after, array $jumpTargets): array
    {
        $stmts = array_values($stmts);
        $pairs = [];
        foreach ($stmts as $index => $stmt) {
            $next = $this->resolveNext(array_slice($stmts, $index + 1), $after, $jumpTargets);
            $pairs[] = ['statement' => $stmt, 'next' => $next];

            foreach ($this->getNestedLists($stmt, $next, $jumpTargets) as $list) {
                $pairs = array_merge($pairs, $this->findInList($list['stmts'], $list['after'], $list['jumpTargets']));
            }
        }

        return $pairs;
    }

    /**
     * Returns the first statement of the list that runs, or `$after` when there is none.
     *
     * @param array<Stmt> $stmts
     * @param list<array{break: Stmt|null, continue: Stmt|null}> $jumpTargets
     */
    private function resolveNext(array $stmts, ?Stmt $after, array $jumpTargets): ?Stmt
    {
        foreach ($stmts as $stmt) {
            // A comment at the end of a block is parsed as a statement that does nothing
            if ($stmt instanceof Nop) {
                continue;
            }

            if (!$stmt instanceof Break_ && !$stmt instanceof Continue_) {
                return $stmt;
            }

            // A jump out of more levels than enclose it doesn't compile, so it's kept as a statement of its own
            $levels = $stmt->num instanceof Int_ ? $stmt->num->value : 1;
            $target = $jumpTargets[count($jumpTargets) - $levels] ?? ['break' => $stmt, 'continue' => $stmt];

            return $stmt instanceof Break_ ? $target['break'] : $target['continue'];
        }

        return $after;
    }

    /**
     * Returns the statement lists nested in the statement, each with the statement that runs once it completes.
     *
     * @param list<array{break: Stmt|null, continue: Stmt|null}> $jumpTargets
     *
     * @return list<array{
     *     stmts: array<Stmt>,
     *     after: Stmt|null,
     *     jumpTargets: list<array{break: Stmt|null, continue: Stmt|null}>
     * }>
     */
    private function getNestedLists(Stmt $stmt, ?Stmt $next, array $jumpTargets): array
    {
        if ($stmt instanceof If_) {
            $lists = [$stmt->stmts];
            foreach ($stmt->elseifs as $elseIf) {
                $lists[] = $elseIf->stmts;
            }

            if ($stmt->else !== null) {
                $lists[] = $stmt->else->stmts;
            }

            return array_map(
                static fn(array $stmts): array => ['stmts' => $stmts, 'after' => $next, 'jumpTargets' => $jumpTargets],
                $lists
            );
        }

        if ($stmt instanceof Block) {
            return [['stmts' => $stmt->stmts, 'after' => $next, 'jumpTargets' => $jumpTargets]];
        }

        if ($stmt instanceof TryCatch) {
            return $this->getTryCatchLists($stmt, $next, $jumpTargets);
        }

        if ($stmt instanceof Switch_) {
            return $this->getSwitchLists($stmt, $next, $jumpTargets);
        }

        if ($stmt instanceof Do_ || $stmt instanceof For_ || $stmt instanceof Foreach_ || $stmt instanceof While_) {
            // The end of the body runs the loop again
            $loopTargets = array_merge($jumpTargets, [['break' => $next, 'continue' => $stmt]]);

            return [['stmts' => $stmt->stmts, 'after' => $stmt, 'jumpTargets' => $loopTargets]];
        }

        return [];
    }

    /**
     * @param list<array{break: Stmt|null, continue: Stmt|null}> $jumpTargets
     *
     * @return list<array{
     *     stmts: array<Stmt>,
     *     after: Stmt|null,
     *     jumpTargets: list<array{break: Stmt|null, continue: Stmt|null}>
     * }>
     */
    private function getTryCatchLists(TryCatch $stmt, ?Stmt $next, array $jumpTargets): array
    {
        // The end of the `try` block or of a `catch` block runs the `finally` block first
        $afterBlocks = $stmt->finally !== null ? $this->resolveNext($stmt->finally->stmts, $next, $jumpTargets) : $next;

        $lists = [['stmts' => $stmt->stmts, 'after' => $afterBlocks, 'jumpTargets' => $jumpTargets]];
        foreach ($stmt->catches as $catch) {
            $lists[] = ['stmts' => $catch->stmts, 'after' => $afterBlocks, 'jumpTargets' => $jumpTargets];
        }

        if ($stmt->finally !== null) {
            $lists[] = ['stmts' => $stmt->finally->stmts, 'after' => $next, 'jumpTargets' => $jumpTargets];
        }

        return $lists;
    }

    /**
     * @param list<array{break: Stmt|null, continue: Stmt|null}> $jumpTargets
     *
     * @return list<array{
     *     stmts: array<Stmt>,
     *     after: Stmt|null,
     *     jumpTargets: list<array{break: Stmt|null, continue: Stmt|null}>
     * }>
     */
    private function getSwitchLists(Switch_ $stmt, ?Stmt $next, array $jumpTargets): array
    {
        // PHP treats `switch` as a loop for `continue`, which leaves it like `break`
        $switchTargets = array_merge($jumpTargets, [['break' => $next, 'continue' => $next]]);

        $cases = array_values($stmt->cases);
        $lists = [];
        foreach ($cases as $index => $case) {
            // Without `break`, the end of a case falls through to the statements of the cases after it
            $followingStmts = [];
            foreach (array_slice($cases, $index + 1) as $followingCase) {
                $followingStmts = array_merge($followingStmts, $followingCase->stmts);
            }

            $lists[] = [
                'stmts' => $case->stmts,
                'after' => $this->resolveNext($followingStmts, $next, $switchTargets),
                'jumpTargets' => $switchTargets,
            ];
        }

        return $lists;
    }
}
