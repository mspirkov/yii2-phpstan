<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Matchers\PathMatcher;

/**
 * Resolves `@alias/...` paths with the `aliases` parameter, taking the value of an alias set as a list for the file.
 *
 * @internal
 */
final class AliasResolver
{
    private const PARAMETER = 'mspirkovYii2.aliases';

    /** @var array<string, string|list<array{paths: list<string>, value: string}>> */
    private array $aliases = [];

    private PathMatcher $pathMatcher;

    /** @var array<string, array<string, string>> */
    private array $fileAliases = [];

    /**
     * @param array<string, string|list<array{paths: list<string>, value: string}>> $aliases
     */
    public function __construct(
        array $aliases,
        PathMatcher $pathMatcher
    ) {
        foreach ($aliases as $name => $alias) {
            $this->aliases[$name] = is_string($alias) ? $alias : array_map(
                static fn(array $entry): array => [
                    'paths' => $pathMatcher->resolveRealPaths($entry['paths'], self::PARAMETER),
                    'value' => $entry['value'],
                ],
                $alias
            );
        }

        $this->pathMatcher = $pathMatcher;
    }

    /**
     * Returns the resolved path along with the alias it was resolved through, or `null` when no alias matches.
     *
     * @return array{path: string, alias: string}|null
     */
    public function resolve(string $path, string $file): ?array
    {
        foreach ($this->getAliases($file) as $name => $value) {
            if (strncmp($path . '/', $name . '/', strlen($name) + 1) === 0) {
                return ['path' => rtrim($value, '/\\') . substr($path, strlen($name)), 'alias' => $name];
            }
        }

        return null;
    }

    /**
     * Returns the root alias of the path, the part before its first `/`.
     */
    public function getRoot(string $path): string
    {
        $separatorPosition = strpos($path, '/');

        return $separatorPosition === false ? $path : substr($path, 0, $separatorPosition) . '';
    }

    /**
     * @return array<string, string>
     */
    private function getAliases(string $file): array
    {
        if (!isset($this->fileAliases[$file])) {
            $aliases = [];
            foreach ($this->aliases as $name => $alias) {
                $value = is_string($alias) ? $alias : $this->findPathValue($alias, $file);
                if ($value !== null) {
                    $aliases[$name] = $value;
                }
            }

            // The longest first, so that the most specific alias wins, as in `Yii::getAlias()`
            uksort($aliases, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
            $this->fileAliases[$file] = $aliases;
        }

        return $this->fileAliases[$file];
    }

    /**
     * Returns the value of the entry with the closest path to the file, the last one of several equally close, or
     * `null` when no entry covers the file.
     *
     * @param list<array{paths: list<string>, value: string}> $entries
     */
    private function findPathValue(array $entries, string $file): ?string
    {
        $indexes = $this->pathMatcher->findClosestPathIndexes($file, array_column($entries, 'paths'));
        $index = array_pop($indexes);

        return $index === null ? null : $entries[$index]['value'];
    }
}
