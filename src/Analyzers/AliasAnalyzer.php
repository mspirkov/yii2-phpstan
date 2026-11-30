<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

final class AliasAnalyzer
{
    private const PARAMETER = 'mspirkovYii2.aliases';

    /** @var array<string, string|list<array{paths: list<string>, value: string}>> */
    private array $aliases = [];

    private PathAnalyzer $pathAnalyzer;

    /** @var array<string, array<string, string>> */
    private array $fileAliases = [];

    /**
     * @param array<string, string|list<array{paths: list<string>, value: string}>> $aliases
     */
    public function __construct(array $aliases, PathAnalyzer $pathAnalyzer)
    {
        foreach ($aliases as $name => $alias) {
            $this->aliases[$name] = is_string($alias) ? $alias : array_map(
                static fn(array $entry): array => [
                    'paths' => $pathAnalyzer->resolveRealPaths($entry['paths'], self::PARAMETER),
                    'value' => $entry['value'],
                ],
                $alias
            );
        }

        $this->pathAnalyzer = $pathAnalyzer;
    }

    /**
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

            uksort($aliases, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
            $this->fileAliases[$file] = $aliases;
        }

        return $this->fileAliases[$file];
    }

    /**
     * @param list<array{paths: list<string>, value: string}> $entries
     */
    private function findPathValue(array $entries, string $file): ?string
    {
        $indexes = $this->pathAnalyzer->findClosestPathIndexes($file, array_column($entries, 'paths'));
        $index = array_pop($indexes);

        return $index === null ? null : $entries[$index]['value'];
    }
}
