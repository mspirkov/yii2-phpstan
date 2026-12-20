<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Matchers;

/**
 * Matches namespaces against configured ones, like the namespaces of the `viewPaths` parameter.
 *
 * @internal
 */
final class NamespaceMatcher
{
    /**
     * Returns the longest of the namespaces that is the namespace or one of its parents, or `null` when none is.
     *
     * @param list<string> $namespaces
     */
    public function findClosestNamespace(string $namespace, array $namespaces): ?string
    {
        $closestNamespace = null;

        foreach ($namespaces as $candidate) {
            if (
                ($namespace === $candidate || strncmp($namespace, $candidate . '\\', strlen($candidate) + 1) === 0)
                && ($closestNamespace === null || strlen($candidate) > strlen($closestNamespace))
            ) {
                $closestNamespace = $candidate;
            }
        }

        return $closestNamespace;
    }
}
