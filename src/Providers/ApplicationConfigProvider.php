<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Providers;

use MSpirkov\Yii2\PHPStan\Matchers\PathMatcher;
use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;
use yii\base\InvalidConfigException;
use yii\helpers\ArrayHelper;

/**
 * Loads the application configs of the `applicationConfigs` parameter and finds those that apply to a file. The files
 * they're made of, with the files those include, go into the hash of the result cache.
 *
 * @internal
 */
final class ApplicationConfigProvider implements ResultCacheMetaExtension
{
    /** @var list<array{paths: list<string>, files: list<string>}> */
    private array $applicationConfigs = [];

    /** @var list<string> */
    private array $bootstrapFiles;

    private PathMatcher $pathMatcher;

    /** @var array<int, array<mixed>> */
    private array $mergedConfigs = [];

    /** @var array<string, array<mixed>> */
    private array $loadedFiles = [];

    /** @var array<string, true> */
    private array $includedFiles = [];

    /** @var array<string, list<int>> */
    private array $fileConfigIndexes = [];

    /**
     * @param list<array{paths: list<string>, files: list<string>}> $applicationConfigs
     * @param list<string> $bootstrapFiles
     */
    public function __construct(
        array $applicationConfigs,
        array $bootstrapFiles,
        PathMatcher $pathMatcher
    ) {
        foreach ($applicationConfigs as $applicationConfig) {
            $this->applicationConfigs[] = [
                'paths' => $pathMatcher->resolveRealPaths(
                    $applicationConfig['paths'],
                    'mspirkovYii2.applicationConfigs'
                ),
                'files' => $applicationConfig['files'],
            ];
        }

        $this->bootstrapFiles = $bootstrapFiles;
        $this->pathMatcher = $pathMatcher;
    }

    /**
     * Returns the merged configs of the entries whose paths are the most specific for the file, none outside them.
     *
     * @return list<array<mixed>>
     */
    public function findConfigs(string $file): array
    {
        if (!isset($this->fileConfigIndexes[$file])) {
            $this->fileConfigIndexes[$file] = $this->pathMatcher->findClosestPathIndexes(
                $file,
                array_column($this->applicationConfigs, 'paths')
            );
        }

        return array_map(fn(int $index): array => $this->getConfig($index), $this->fileConfigIndexes[$file]);
    }

    /**
     * Returns the merged configs of all the entries.
     *
     * @return list<array<mixed>>
     */
    public function getConfigs(): array
    {
        return array_map(fn(int $index): array => $this->getConfig($index), array_keys($this->applicationConfigs));
    }

    public function getKey(): string
    {
        return 'mspirkovYii2.applicationConfigs';
    }

    public function getHash(): string
    {
        // Loads every config, so that all the files they include are known
        $this->getConfigs();

        $files = array_keys($this->includedFiles);
        sort($files);

        return sha1(implode("\n", array_map(
            static fn(string $file): string => $file . ':' . sha1_file($file),
            $files
        )));
    }

    /**
     * @return array<mixed>
     */
    private function getConfig(int $index): array
    {
        if (!isset($this->mergedConfigs[$index])) {
            $config = [];

            // Later files override earlier ones, the way the entry scripts of yii2-app-advanced merge their configs
            foreach ($this->applicationConfigs[$index]['files'] as $file) {
                $config = ArrayHelper::merge($config, $this->loadFile($file));
            }

            $this->mergedConfigs[$index] = $config;
        }

        return $this->mergedConfigs[$index];
    }

    /**
     * @return array<mixed>
     */
    private function loadFile(string $file): array
    {
        $path = realpath($file);
        if ($path === false || !is_file($path)) {
            throw new InvalidConfigException(sprintf('Application config file "%s" does not exist.', $file));
        }

        if (!isset($this->loadedFiles[$path])) {
            $this->loadBootstrapFiles();

            $includedFiles = get_included_files();
            $config = (static fn(string $file) => require $file)($path);
            if (!is_array($config)) {
                throw new InvalidConfigException(sprintf('Application config file "%s" must return an array.', $file));
            }

            // The config depends on the files it includes, e.g. its params, so they go into the hash as well
            foreach (array_merge([$path], array_diff(get_included_files(), $includedFiles)) as $includedFile) {
                $this->includedFiles[$includedFile] = true;
            }

            $this->loadedFiles[$path] = $config;
        }

        return $this->loadedFiles[$path];
    }

    /**
     * PHPStan runs the bootstrapFiles only once the analysis starts, after the result cache has called
     * getHash(), but the configs may rely on what they define. require_once, as in PHPStan, keeps them
     * from running twice.
     */
    private function loadBootstrapFiles(): void
    {
        foreach ($this->bootstrapFiles as $file) {
            if (!is_file($file)) {
                throw new InvalidConfigException(sprintf('Bootstrap file "%s" does not exist.', $file));
            }

            (static function (string $file): void {
                require_once $file;
            })($file);
        }
    }
}
