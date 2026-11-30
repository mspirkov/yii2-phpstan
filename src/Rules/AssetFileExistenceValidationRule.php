<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\AliasAnalyzer;
use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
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
 * @implements Rule<InClassNode>
 */
final class AssetFileExistenceValidationRule implements Rule
{
    /** @var list<string> */
    private const FILE_PROPERTIES = ['css', 'js'];

    private AliasAnalyzer $aliasAnalyzer;

    private ClassNodeFinder $classNodeFinder;

    private ExpressionValueResolver $expressionValueResolver;

    public function __construct(
        AliasAnalyzer $aliasAnalyzer,
        ClassNodeFinder $classNodeFinder,
        ExpressionValueResolver $expressionValueResolver
    ) {
        $this->aliasAnalyzer = $aliasAnalyzer;
        $this->classNodeFinder = $classNodeFinder;
        $this->expressionValueResolver = $expressionValueResolver;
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

        $directory = $this->findDirectory($bundle);
        if ($directory === null) {
            return [];
        }

        $files = $this->findLocalFiles($bundle, $directory['line']);
        if ($files === []) {
            return [];
        }

        $path = $directory['path'];
        if (strncmp($path, '@', 1) === 0) {
            $line = $directory['line'] ?? $files[0]['line'];

            return $this->checkAliasedFiles($files, $path, $line, $scope->getFile());
        }

        if (!$this->isAbsolutePath($path)) {
            return [];
        }

        return $this->checkFiles($files, rtrim($path, '/\\'), null);
    }

    /**
     * @param non-empty-list<array{file: string, line: int}> $files
     *
     * @return list<IdentifierRuleError>
     */
    private function checkAliasedFiles(array $files, string $path, int $line, string $file): array
    {
        $resolution = $this->aliasAnalyzer->resolve($path, $file);
        if ($resolution === null) {
            return [
                ErrorBuilder::build(
                    sprintf(
                        'Asset path "%s" uses the alias "%s" that cannot be resolved. Add it to the "mspirkovYii2.aliases" parameter.',
                        $path,
                        $this->aliasAnalyzer->getRoot($path)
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
            )
        );
    }

    /**
     * @param non-empty-list<array{file: string, line: int}> $files
     *
     * @return list<IdentifierRuleError>
     */
    private function checkFiles(array $files, string $directory, ?string $tip): array
    {
        $errors = [];
        foreach ($files as $file) {
            $path = $directory . '/' . $file['file'];
            if (is_file($path)) {
                continue;
            }

            $errors[] = ErrorBuilder::build(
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
     * @return array{path: string, line: int|null}|null `line` when this class declares the directory
     */
    private function findDirectory(ClassReflection $bundle): ?array
    {
        $sourcePath = $this->findPath($bundle, 'sourcePath');
        $basePath = $this->findPath($bundle, 'basePath');
        $baseUrl = $this->findPath($bundle, 'baseUrl');
        if ($sourcePath === null || $basePath === null || $baseUrl === null) {
            return null;
        }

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
     * @return array{path: string|null, line: int|null}|null `null` when the value isn't known statically
     */
    private function findPath(ClassReflection $bundle, string $propertyName): ?array
    {
        $declaration = $this->findDeclaration($bundle, $propertyName);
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
    private function findLocalFiles(ClassReflection $bundle, ?int $directoryLine): array
    {
        $files = [];
        foreach (self::FILE_PROPERTIES as $propertyName) {
            $declaration = $this->findDeclaration($bundle, $propertyName);
            if ($declaration === null || !$declaration['default'] instanceof Array_) {
                continue;
            }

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

    private function findLocalFile(Expr $entry, InitializerExprContext $context): ?string
    {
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

        if (!Url::isRelative($file) || strncmp($file, '/', 1) === 0) {
            return null;
        }

        return substr($file, 0, strcspn($file, '?#')) . '';
    }

    /**
     * @return array{default: Expr|null, context: InitializerExprContext, declared: bool}|null
     */
    private function findDeclaration(ClassReflection $bundle, string $propertyName): ?array
    {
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
