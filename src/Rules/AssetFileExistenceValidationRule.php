<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Factories\ErrorFactory;
use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Resolvers\AliasResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use MSpirkov\Yii2\PHPStan\Trackers\FileDependencyTracker;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use yii\helpers\Url;
use yii\web\AssetBundle;

/**
 * Reports the local `css` and `js` files of an asset bundle that are missing from the directory the bundle takes them
 * from, and an alias of that directory that can't be resolved.
 *
 * @implements Rule<InClassNode>
 *
 * @internal
 */
final class AssetFileExistenceValidationRule implements Rule
{
    /** @var list<string> */
    private const FILE_PROPERTIES = ['css', 'js'];

    private AliasResolver $aliasResolver;

    private ClassNodeFinder $classNodeFinder;

    private ExpressionValueResolver $expressionValueResolver;

    private FileDependencyTracker $fileDependencyTracker;

    public function __construct(
        AliasResolver $aliasResolver,
        ClassNodeFinder $classNodeFinder,
        ExpressionValueResolver $expressionValueResolver,
        FileDependencyTracker $fileDependencyTracker
    ) {
        $this->aliasResolver = $aliasResolver;
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->fileDependencyTracker = $fileDependencyTracker;
    }

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $bundle = $node->getClassReflection();
        if (!$bundle->isSubclassOf(AssetBundle::class)) {
            return [];
        }

        $directory = $this->findDirectory($bundle, $scope);
        if ($directory === null) {
            return [];
        }

        $files = $this->findLocalFiles($bundle, $directory['line'], $scope);
        if ($files === []) {
            return [];
        }

        $path = $directory['path'];
        if (strncmp($path, '@', 1) === 0) {
            // An inherited directory has no line in this file, so the error goes on the first file this class lists
            $line = $directory['line'] ?? $files[0]['line'];

            return $this->checkAliasedFiles($files, $path, $line, $scope);
        }

        // A relative directory is resolved against the working directory at runtime, which isn't known here
        if (!$this->isAbsolutePath($path)) {
            return [];
        }

        return $this->checkFiles($files, rtrim($path, '/\\'), null, $scope);
    }

    /**
     * Checks the files in a directory given by an alias, resolved with the `aliases` parameter for the code in the
     * file. An alias it can't resolve is reported on the line instead.
     *
     * @param non-empty-list<array{file: string, line: int}> $files
     *
     * @return list<IdentifierRuleError>
     */
    private function checkAliasedFiles(array $files, string $path, int $line, Scope $scope): array
    {
        $resolution = $this->aliasResolver->resolve($path, $scope->getFile());
        if ($resolution === null) {
            return [
                ErrorFactory::create(
                    sprintf(
                        'Asset path "%s" uses the alias "%s" that cannot be resolved. Add it to the "mspirkovYii2.aliases" parameter.',
                        $path,
                        $this->aliasResolver->getRoot($path)
                    ),
                    Identifiers::ASSET_FILE_EXISTENCE_VALIDATION,
                    $line
                ),
            ];
        }

        return $this->checkFiles(
            $files,
            rtrim($resolution['path'], '/\\'),
            sprintf(
                'The asset path is built from the "%s" alias set in the "mspirkovYii2.aliases" parameter. It may point to the wrong directory.',
                $resolution['alias']
            ),
            $scope
        );
    }

    /**
     * @param non-empty-list<array{file: string, line: int}> $files
     *
     * @return list<IdentifierRuleError>
     */
    private function checkFiles(array $files, string $directory, ?string $tip, Scope $scope): array
    {
        $errors = [];
        foreach ($files as $file) {
            $path = $directory . '/' . $file['file'];
            $this->fileDependencyTracker->trackFile($path, $scope);
            if (is_file($path)) {
                continue;
            }

            $errors[] = ErrorFactory::create(
                sprintf(
                    'Asset file "%s" does not exist at "%s". Check the file path or create the file.',
                    $file['file'],
                    $path
                ),
                Identifiers::ASSET_FILE_EXISTENCE_VALIDATION,
                $file['line'],
                $tip
            );
        }

        return $errors;
    }

    /**
     * Returns the directory the files are taken from, or `null` when it isn't set or isn't known statically.
     *
     * @return array{path: string, line: int|null}|null `line` when this class declares the directory
     */
    private function findDirectory(ClassReflection $bundle, Scope $scope): ?array
    {
        $sourcePath = $this->findPath($bundle, 'sourcePath', $scope);
        $basePath = $this->findPath($bundle, 'basePath', $scope);
        $baseUrl = $this->findPath($bundle, 'baseUrl', $scope);
        if ($sourcePath === null || $basePath === null || $baseUrl === null) {
            return null;
        }

        // `AssetBundle::publish()` publishes `sourcePath` only when `basePath` or `baseUrl` isn't set, otherwise
        // the files are served from `basePath`
        $directory = $sourcePath;
        if ($sourcePath['path'] === null || $this->isPublished($basePath['path'], $baseUrl['path'])) {
            $directory = $basePath;
        }

        $path = $directory['path'];

        return $path === null ? null : ['path' => $path, 'line' => $directory['line']];
    }

    private function isPublished(?string $basePath, ?string $baseUrl): bool
    {
        return $basePath !== null && $baseUrl !== null;
    }

    /**
     * Reads the default value of a path property. The path is `null` when the property isn't set, and the line is known
     * only when this class declares it.
     *
     * @return array{path: string|null, line: int|null}|null `null` when the value isn't known statically
     */
    private function findPath(ClassReflection $bundle, string $propertyName, Scope $scope): ?array
    {
        $declaration = $this->findDeclaration($bundle, $propertyName, $scope);
        if ($declaration === null) {
            return null;
        }

        $default = $declaration['default'];
        if ($default === null || $this->expressionValueResolver->isNullExpression($default)) {
            return ['path' => null, 'line' => null];
        }

        $path = $this->expressionValueResolver->getSingleInitializerStringValue($default, $declaration['context']);
        if ($path === null) {
            return null;
        }

        return ['path' => $path, 'line' => $declaration['declared'] ? $default->getStartLine() : null];
    }

    /**
     * @return list<array{file: string, line: int}>
     */
    private function findLocalFiles(ClassReflection $bundle, ?int $directoryLine, Scope $scope): array
    {
        $files = [];
        foreach (self::FILE_PROPERTIES as $propertyName) {
            $declaration = $this->findDeclaration($bundle, $propertyName, $scope);
            if ($declaration === null || !$declaration['default'] instanceof Array_) {
                continue;
            }

            // Inherited files are left to the class declaring them unless this class declares their directory.
            // Their own lines are in another file, so they're reported on the line of the directory.
            $inheritedLine = $declaration['declared'] ? null : $directoryLine;
            if (!$declaration['declared'] && $inheritedLine === null) {
                continue;
            }

            foreach ($declaration['default']->items as $item) {
                $file = $this->findLocalFile($item->value, $declaration['context']);
                if ($file !== null) {
                    $files[] = ['file' => $file, 'line' => $inheritedLine ?? $item->getStartLine()];
                }
            }
        }

        return $files;
    }

    /**
     * Returns the file an entry lists, without a query string or a fragment, or `null` for a URL, a path from the web
     * root or a value that isn't known statically.
     */
    private function findLocalFile(Expr $entry, InitializerExprContext $context): ?string
    {
        // An array entry is the file followed by its HTML options
        if ($entry instanceof Array_) {
            $firstItem = $entry->items[0] ?? null;
            if ($firstItem === null) {
                return null;
            }

            $entry = $firstItem->value;
        }

        $file = $this->expressionValueResolver->getSingleInitializerStringValue($entry, $context);
        if ($file === null) {
            return null;
        }

        // `AssetManager::getActualAssetUrl()` uses a URL or a path from the web root as it is, not as a bundle file
        if (!Url::isRelative($file) || strncmp($file, '/', 1) === 0) {
            return null;
        }

        return substr($file, 0, strcspn($file, '?#')) . '';
    }

    /**
     * Reads a property in the class that declares it: its default value, the context to resolve that in, and whether
     * the bundle itself declares it. Returns `null` when the property isn't found in the body of a class, e.g. it comes
     * from a trait.
     *
     * @return array{default: Expr|null, context: InitializerExprContext, declared: bool}|null
     */
    private function findDeclaration(ClassReflection $bundle, string $propertyName, Scope $scope): ?array
    {
        $this->fileDependencyTracker->trackProperty($bundle, $propertyName, $scope);
        $declaringClass = $bundle->getNativeProperty($propertyName)->getDeclaringClass();
        $property = $this->classNodeFinder->findProperty($declaringClass, $propertyName);
        if ($property === null) {
            return null;
        }

        return [
            'default' => $property->default,
            'context' => InitializerExprContext::fromClassReflection($declaringClass),
            'declared' => $declaringClass->getName() === $bundle->getName(),
        ];
    }

    private function isAbsolutePath(string $path): bool
    {
        return strncmp($path, '/', 1) === 0 || preg_match('/^[a-zA-Z]:[\/\\\\]/', $path) === 1;
    }
}
