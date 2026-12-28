<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Finders;

use Closure;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure as ClosureNode;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use ReflectionFunction;

/**
 * Finds the declaration of a closure from the application configs, which are loaded by running them.
 *
 * @internal
 */
final class ClosureNodeFinder
{
    private Parser $parser;

    public function __construct(Parser $parser)
    {
        $this->parser = $parser;
    }

    /**
     * Returns `null` when the closure isn't declared in a file or can't be told apart from another one there.
     *
     * @param Closure(mixed ...): mixed $closure
     *
     * @return ArrowFunction|ClosureNode|null
     */
    public function find(Closure $closure): ?Node
    {
        $reflection = new ReflectionFunction($closure);
        $file = $reflection->getFileName();
        if ($file === false) {
            return null;
        }

        $nodes = [];
        foreach ((new NodeFinder())->find($this->parser->parseFile($file), static fn(): bool => true) as $node) {
            if (!$node instanceof ArrowFunction && !$node instanceof ClosureNode) {
                continue;
            }

            if (
                $node->getStartLine() === $reflection->getStartLine()
                && $node->getEndLine() === $reflection->getEndLine()
            ) {
                $nodes[] = $node;
            }
        }

        // Closures that start and end on the same lines, e.g. one returning another, can't be told apart
        return count($nodes) === 1 ? $nodes[0] : null;
    }
}
