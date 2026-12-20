<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Matchers;

use yii\base\InvalidConfigException;

/**
 * Checks and matches the paths of path-scoped parameters like `applicationConfigs`, `yiiAppTypes` and `aliases`.
 *
 * @internal
 */
final class PathMatcher
{
    /**
     * Returns the real paths of the parameter's paths, with the paths a `glob()` pattern matches in place of the
     * pattern, and throws when one of them matches nothing.
     *
     * @param list<string> $paths
     *
     * @return list<string>
     */
    public function resolveRealPaths(array $paths, string $parameter): array
    {
        $realPaths = [];
        foreach ($paths as $path) {
            $matchedPaths = $this->findRealPaths($path);
            if ($matchedPaths === []) {
                throw new InvalidConfigException(sprintf(
                    'Path "%s" of the "%s" parameter does not exist.',
                    $path,
                    $parameter
                ));
            }

            array_push($realPaths, ...$matchedPaths);
        }

        return $realPaths;
    }

    /**
     * Returns the indexes of the path lists that contain the most specific path of the file, several when they
     * list the same path.
     *
     * @param array<int, list<string>> $pathLists real paths
     *
     * @return list<int>
     */
    public function findClosestPathIndexes(string $file, array $pathLists): array
    {
        $realPath = realpath($file);
        $file = $realPath === false ? $file : $realPath;

        $indexes = [];
        $longestLength = 0;
        foreach ($pathLists as $index => $paths) {
            foreach ($paths as $path) {
                $length = strlen($path);
                if (
                    $length < $longestLength
                    || ($file !== $path && strncmp($file, $path . DIRECTORY_SEPARATOR, $length + 1) !== 0)
                ) {
                    continue;
                }

                if ($length > $longestLength) {
                    $indexes = [];
                    $longestLength = $length;
                }

                $indexes[$index] = $index;
            }
        }

        return array_values($indexes);
    }

    /**
     * Returns the real paths that the path matches as a `glob()` pattern, the path itself when it's a literal one.
     *
     * @return list<string>
     */
    private function findRealPaths(string $path): array
    {
        $matchedPaths = glob($path);

        $realPaths = [];
        foreach ($matchedPaths === false ? [] : $matchedPaths as $matchedPath) {
            $realPath = realpath($matchedPath);

            // A broken symlink matches as well, but has no real path
            if ($realPath !== false) {
                $realPaths[] = $realPath;
            }
        }

        return $realPaths;
    }
}
