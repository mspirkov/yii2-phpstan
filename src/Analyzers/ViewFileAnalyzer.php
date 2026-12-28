<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Matchers\NamespaceMatcher;
use MSpirkov\Yii2\PHPStan\Resolvers\AliasResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use MSpirkov\Yii2\PHPStan\Trackers\FileDependencyTracker;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use yii\base\Controller;
use yii\base\Widget;
use yii\helpers\Inflector;

/**
 * Resolves view names to view files the way `View::findViewFile()` does, to find the views that don't exist.
 *
 * @internal
 */
final class ViewFileAnalyzer
{
    private const CONTROLLER_SUFFIX = 'Controller';

    /** @var list<string> */
    private const CONTROLLERS_DIRECTORIES = ['controllers', 'Controllers'];

    /** @var list<string> */
    private const VIEWS_DIRECTORIES = ['views', 'Views'];

    /** @var list<string> */
    private array $extensions;

    /** @var array<string, string> */
    private array $viewPaths;

    /** @var array<string, string>|null */
    private ?array $viewDirectories = null;

    private AliasResolver $aliasResolver;

    private ExpressionValueResolver $expressionValueResolver;

    private FileDependencyTracker $fileDependencyTracker;

    private NamespaceMatcher $namespaceMatcher;

    /**
     * @param list<string> $extensions
     * @param array<string, string> $viewPaths
     */
    public function __construct(
        array $extensions,
        array $viewPaths,
        AliasResolver $aliasResolver,
        ExpressionValueResolver $expressionValueResolver,
        FileDependencyTracker $fileDependencyTracker,
        NamespaceMatcher $namespaceMatcher
    ) {
        $this->extensions = $extensions;
        $this->viewPaths = $viewPaths;
        $this->aliasResolver = $aliasResolver;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->fileDependencyTracker = $fileDependencyTracker;
        $this->namespaceMatcher = $namespaceMatcher;
    }

    /**
     * Checks whether the file is in a configured views directory or in a directory named `views` or `Views`.
     */
    public function isViewFile(string $file): bool
    {
        return $this->findViewsDirectory($file) !== null;
    }

    public function getViewName(MethodCall $call, Scope $scope): ?string
    {
        $viewArg = $call->getArgs()[0] ?? null;
        if ($viewArg === null || $viewArg->unpack) {
            return null;
        }

        return $this->expressionValueResolver->getSingleStringValue($viewArg->value, $scope);
    }

    /**
     * Returns the problem with a view the controller renders, or `null` when the view exists or can't be resolved. The
     * aliases are those for the code in the file of the scope.
     *
     * @return array{message: string, tip: string|null}|null
     */
    public function findControllerViewProblem(ClassReflection $controller, string $view, Scope $scope): ?array
    {
        return $this->findViewProblem($view, $this->locateControllerViews($controller, $scope), $scope);
    }

    /**
     * Returns the problem with a view the widget renders, as `findControllerViewProblem()` does. `/...` names are never
     * resolved.
     *
     * @return array{message: string, tip: string|null}|null
     */
    public function findWidgetViewProblem(ClassReflection $widget, string $view, Scope $scope): ?array
    {
        return $this->findViewProblem($view, $this->locateWidgetViews($widget), $scope);
    }

    /**
     * Returns the problem with a view rendered from the view file, as `findControllerViewProblem()` does. Without a
     * view file, only `@alias/...` and `//...` names are resolved.
     *
     * @return array{message: string, tip: string|null}|null
     */
    public function findRenderedViewProblem(?string $viewFile, string $view, Scope $scope): ?array
    {
        return $this->findViewProblem(
            $view,
            $viewFile === null ? null : $this->locateViewFileViews($viewFile, $scope),
            $scope
        );
    }

    /**
     * @param array{viewsDirectory: string|null, directory: string}|null $location
     *
     * @return array{message: string, tip: string|null}|null
     */
    private function findViewProblem(string $view, ?array $location, Scope $scope): ?array
    {
        $resolution = $this->resolveViewPath($view, $location, $scope);
        if ($resolution['unresolvedAlias'] !== null) {
            return [
                'message' => sprintf(
                    'View "%s" uses the alias "%s" that cannot be resolved. Add it to the "mspirkovYii2.aliases" parameter.',
                    $view,
                    $resolution['unresolvedAlias']
                ),
                'tip' => null,
            ];
        }

        if ($resolution['path'] === null || $this->hasViewFile($resolution['path'], $scope)) {
            return null;
        }

        return [
            'message' => sprintf(
                'View "%s" does not exist at "%s". Check the view name or create the view file.',
                $view,
                $this->getExpectedViewFile($resolution['path'])
            ),
            'tip' => $resolution['alias'] === null
                ? null
                : sprintf(
                    'The view path is built from the "%s" alias set in the "mspirkovYii2.aliases" parameter. It may point to the wrong directory.',
                    $resolution['alias']
                ),
        ];
    }

    /**
     * Resolves the view as `View::findViewFile()` does: `@...` is an alias and `//...` is in the application's views,
     * while `/...` is in the location's `viewsDirectory` and other names are relative to its `directory`. The path is
     * `null` when the view can't be resolved.
     *
     * @param array{viewsDirectory: string|null, directory: string}|null $location
     *
     * @return array{
     *     path: string|null,
     *     alias: string|null,
     *     unresolvedAlias: string|null,
     * }
     */
    private function resolveViewPath(string $view, ?array $location, Scope $scope): array
    {
        if (strncmp($view, '@', 1) === 0) {
            return $this->resolveAliasedPath($view, $scope->getFile());
        }

        if (strncmp($view, '//', 2) === 0) {
            $resolution = $this->resolveAliasedPath('@app', $scope->getFile());
            if ($resolution['path'] !== null) {
                $resolution['path'] = $this->findViewsDirectoryIn($resolution['path'], $scope) . '/' . ltrim($view, '/');
            }

            return $resolution;
        }

        $directoryKey = strncmp($view, '/', 1) === 0 ? 'viewsDirectory' : 'directory';
        $directory = $location[$directoryKey] ?? null;

        return [
            'path' => $directory === null ? null : $directory . '/' . ltrim($view, '/'),
            'alias' => null,
            'unresolvedAlias' => null,
        ];
    }

    /**
     * @return array{path: string|null, alias: string|null, unresolvedAlias: string|null}
     */
    private function resolveAliasedPath(string $alias, string $file): array
    {
        $resolution = $this->aliasResolver->resolve($alias, $file);
        if ($resolution === null) {
            return [
                'path' => null,
                'alias' => null,
                'unresolvedAlias' => $this->aliasResolver->getRoot($alias),
            ];
        }

        return [
            'path' => $resolution['path'],
            'alias' => $resolution['alias'],
            'unresolvedAlias' => null,
        ];
    }

    /**
     * Returns the views directory of the controller's module and the view directory of the controller, or `null` when
     * they can't be located.
     *
     * @return array{viewsDirectory: string, directory: string}|null
     */
    private function locateControllerViews(ClassReflection $controller, Scope $scope): ?array
    {
        // An abstract controller renders from the view path of each subclass
        if ($controller->isAbstract()) {
            return null;
        }

        $segments = explode('\\', $controller->getName());
        $shortName = array_pop($segments);
        if (substr($shortName, -strlen(self::CONTROLLER_SUFFIX)) !== self::CONTROLLER_SUFFIX) {
            return null;
        }

        $name = substr($shortName, 0, -strlen(self::CONTROLLER_SUFFIX)) . '';
        if ($name === '') {
            return null;
        }

        // A controller that overrides `getViewPath()` keeps its views elsewhere
        if ($controller->getNativeMethod('getViewPath')->getDeclaringClass()->getName() !== Controller::class) {
            return null;
        }

        $configuredNamespace = $this->findConfiguredNamespace($segments);
        if ($configuredNamespace !== null) {
            return $this->createControllerLocation(
                $this->getViewDirectories()[$configuredNamespace],
                array_slice($segments, substr_count($configuredNamespace, '\\') + 1),
                $name
            );
        }

        $controllersIndexes = array_keys(array_filter(
            $segments,
            static fn(string $segment): bool => in_array($segment, self::CONTROLLERS_DIRECTORIES, true)
        ));

        if ($controllersIndexes === []) {
            return null;
        }

        /** @var string $controllerFilename */
        $controllerFilename = $controller->getFileName();
        $prefixSegments = array_slice($segments, end($controllersIndexes) + 1);
        $controllersDirectory = dirname($controllerFilename, count($prefixSegments) + 1);

        // The directory of the file has to follow its namespace up to `controllers`
        if (!in_array(basename($controllersDirectory), self::CONTROLLERS_DIRECTORIES, true)) {
            return null;
        }

        // A module keeps `views` next to `controllers`, both in its base path
        return $this->createControllerLocation(
            $this->findViewsDirectoryIn(dirname($controllersDirectory), $scope),
            $prefixSegments,
            $name
        );
    }

    /**
     * Returns the view directory of the widget, or `null` when it can't be located.
     *
     * @return array{viewsDirectory: null, directory: string}|null
     */
    private function locateWidgetViews(ClassReflection $widget): ?array
    {
        // An abstract widget, like the base class itself, renders from the view path of each subclass
        if ($widget->isAbstract() || $widget->getName() === Widget::class) {
            return null;
        }

        // A widget that overrides `getViewPath()` keeps its views elsewhere
        if ($widget->getNativeMethod('getViewPath')->getDeclaringClass()->getName() !== Widget::class) {
            return null;
        }

        /** @var string $widgetFilename */
        $widgetFilename = $widget->getFileName();

        return [
            // `/...` names are in the views of the active controller's module, which the widget doesn't determine
            'viewsDirectory' => null,
            'directory' => dirname($widgetFilename) . '/views',
        ];
    }

    /**
     * @param list<string> $namespaceSegments
     */
    private function findConfiguredNamespace(array $namespaceSegments): ?string
    {
        return $this->namespaceMatcher->findClosestNamespace(
            implode('\\', $namespaceSegments),
            array_keys($this->getViewDirectories())
        );
    }

    /**
     * @param list<string> $prefixSegments
     *
     * @return array{viewsDirectory: string, directory: string}
     */
    private function createControllerLocation(string $viewsDirectory, array $prefixSegments, string $name): array
    {
        // The ID that `Controller::getViewPath()` appends, e.g. `admin/user-profile` for `admin\UserProfileController`
        $controllerId = implode('/', array_merge($prefixSegments, [Inflector::camel2id($name)]));

        return ['viewsDirectory' => $viewsDirectory, 'directory' => $viewsDirectory . '/' . $controllerId];
    }

    /**
     * @return array{viewsDirectory: string|null, directory: string}|null
     */
    private function locateViewFileViews(string $viewFile, Scope $scope): ?array
    {
        $viewsDirectory = $this->findViewsDirectory($viewFile);
        if ($viewsDirectory === null) {
            return null;
        }

        return [
            // `/...` names are in the views of the active controller's module, which e.g. a widget's view doesn't determine
            'viewsDirectory' => $this->isModuleViewsDirectory($viewsDirectory, $scope) ? $viewsDirectory : null,
            'directory' => dirname($viewFile),
        ];
    }

    /**
     * Checks whether the views directory is a configured one or is next to the controllers of a module.
     */
    private function isModuleViewsDirectory(string $viewsDirectory, Scope $scope): bool
    {
        foreach ($this->getViewDirectories() as $configuredDirectory) {
            if (realpath($configuredDirectory) === $viewsDirectory) {
                return true;
            }
        }

        foreach (self::CONTROLLERS_DIRECTORIES as $name) {
            if ($this->hasDirectory(dirname($viewsDirectory) . '/' . $name, $scope)) {
                return true;
            }
        }

        return false;
    }

    private function findViewsDirectory(string $file): ?string
    {
        foreach ($this->getViewDirectories() as $configuredDirectory) {
            $realDirectory = realpath($configuredDirectory);
            if ($realDirectory !== false && strncmp($file, $realDirectory . '/', strlen($realDirectory) + 1) === 0) {
                return $realDirectory;
            }
        }

        $directory = dirname($file);

        while (dirname($directory) !== $directory) {
            if (in_array(basename($directory), self::VIEWS_DIRECTORIES, true)) {
                return $directory;
            }

            $directory = dirname($directory);
        }

        return null;
    }

    /**
     * Configured view directories keyed by namespace, the most specific namespace first.
     *
     * @return array<string, string>
     */
    private function getViewDirectories(): array
    {
        if ($this->viewDirectories === null) {
            $directories = [];
            foreach ($this->viewPaths as $namespace => $path) {
                $directories[trim($namespace, '\\')] = rtrim($path, '/\\');
            }

            uksort($directories, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
            $this->viewDirectories = $directories;
        }

        return $this->viewDirectories;
    }

    private function findViewsDirectoryIn(string $parent, Scope $scope): string
    {
        foreach (self::VIEWS_DIRECTORIES as $name) {
            if ($this->hasDirectory($parent . '/' . $name, $scope)) {
                return $parent . '/' . $name;
            }
        }

        // Without either directory, the expected path is in `views`, the default of `Module::getViewPath()`
        return $parent . '/' . self::VIEWS_DIRECTORIES[0];
    }

    private function getExpectedViewFile(string $viewPath): string
    {
        if (pathinfo($viewPath, PATHINFO_EXTENSION) !== '' || $this->extensions === []) {
            return $viewPath;
        }

        return $viewPath . '.' . $this->extensions[0];
    }

    private function hasViewFile(string $viewPath, Scope $scope): bool
    {
        if (pathinfo($viewPath, PATHINFO_EXTENSION) !== '') {
            return $this->hasFile($viewPath, $scope);
        }

        foreach ($this->extensions as $extension) {
            if ($this->hasFile($viewPath . '.' . $extension, $scope)) {
                return true;
            }
        }

        return false;
    }

    private function hasFile(string $file, Scope $scope): bool
    {
        $this->fileDependencyTracker->trackFile($file, $scope);

        return is_file($file);
    }

    private function hasDirectory(string $directory, Scope $scope): bool
    {
        if (is_dir($directory)) {
            return true;
        }

        // An existing directory isn't tracked, since any change of a file in it would count
        $this->fileDependencyTracker->trackMissingDirectory($directory, $scope);

        return false;
    }
}
