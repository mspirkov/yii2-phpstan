<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use Closure;
use MSpirkov\Yii2\PHPStan\Providers\ApplicationConfigProvider;
use MSpirkov\Yii2\PHPStan\Resolvers\ClosureObjectConfigResolver;
use MSpirkov\Yii2\PHPStan\Resolvers\ConfigValueTypeResolver;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\di\Instance;

/**
 * Resolves the types and the configs of the objects that the DI container creates, from the `container` definitions and singletons
 * of the application configs.
 *
 * @internal
 */
final class ContainerDefinitionAnalyzer
{
    private ApplicationConfigProvider $applicationConfigProvider;

    private ClosureObjectConfigResolver $closureObjectConfigResolver;

    private ConfigValueTypeResolver $configValueTypeResolver;

    public function __construct(
        ApplicationConfigProvider $applicationConfigProvider,
        ClosureObjectConfigResolver $closureObjectConfigResolver,
        ConfigValueTypeResolver $configValueTypeResolver
    ) {
        $this->applicationConfigProvider = $applicationConfigProvider;
        $this->closureObjectConfigResolver = $closureObjectConfigResolver;
        $this->configValueTypeResolver = $configValueTypeResolver;
    }

    /**
     * Returns the type `Container::get()` returns for the ID under the configs for the code in the scope's file.
     */
    public function resolveType(string $id, Scope $scope): ?Type
    {
        // A class or an interface ID keeps the type `Container::get()` declares for it
        if ($this->configValueTypeResolver->resolveClassType($id) !== null) {
            return null;
        }

        // The code may run under any of the configs, so each of them has to resolve the type
        $types = [];
        foreach ($this->applicationConfigProvider->findConfigs($scope->getFile()) as $config) {
            $type = $this->resolveNamedType($id, $this->getDefinitions($config), []);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return $types === [] ? null : TypeCombinator::union(...$types);
    }

    /**
     * Returns the type of the object `Yii::createObject()` creates from the definition, using the config's container.
     *
     * @param mixed $type
     * @param array<mixed> $config
     */
    public function resolveYiiCreateObjectType($type, array $config): ?Type
    {
        if (is_string($type)) {
            return $this->resolveNamedType($type, $this->getDefinitions($config), []);
        }

        if ($this->isCallableDefinition($type)) {
            return $this->resolveCallableType($type);
        }

        $class = is_array($type) ? $this->findConfigClassName($type) : null;

        return $class === null ? null : $this->resolveNamedType($class, $this->getDefinitions($config), []);
    }

    /**
     * Returns the class that `Yii::createObject()` takes from the object config, or `null` when the config has none or
     * it isn't a string.
     *
     * @param array<mixed> $objectConfig
     */
    public function findConfigClassName(array $objectConfig): ?string
    {
        // `__class` takes precedence over `class`, as in `Yii::createObject()`
        $class = $objectConfig['__class'] ?? $objectConfig['class'] ?? null;

        return is_string($class) ? $class : null;
    }

    /**
     * Returns the config of the object that `Yii::createObject()` creates from the definition, with its class in `class`
     * and with what the container of the application config adds, or `null` when it can't be told. A value from a
     * closure that can't be told is an `Expr`, as in `ClosureObjectConfigResolver::resolve()`.
     *
     * @param mixed $definition
     * @param array<mixed> $config
     *
     * @return array<mixed>|null
     */
    public function resolveObjectConfig($definition, array $config): ?array
    {
        if ($definition instanceof Closure) {
            return $this->closureObjectConfigResolver->resolve($definition);
        }

        if (is_string($definition)) {
            return $this->resolveNamedConfig($definition, [], $this->getDefinitions($config), []);
        }

        $class = is_array($definition) ? $this->findConfigClassName($definition) : null;
        if (!is_array($definition) || $class === null) {
            return null;
        }

        unset($definition['class'], $definition['__class']);

        return $this->resolveNamedConfig($class, $definition, $this->getDefinitions($config), []);
    }

    /**
     * Returns the definitions and singletons of the config's `container` by ID. Each may be a list of a definition
     * and its constructor parameters, which `Container::setDefinitions()` takes as well.
     *
     * @param array<mixed> $config
     *
     * @return array<mixed>
     */
    private function getDefinitions(array $config): array
    {
        $container = $config['container'] ?? null;
        if (!is_array($container)) {
            return [];
        }

        $definitions = [];
        foreach ($container as $key => $items) {
            if (!in_array($key, ['definitions', 'singletons'], true) || !is_array($items)) {
                continue;
            }

            foreach ($items as $id => $definition) {
                $definitions[$id] = $definition;
            }
        }

        return $definitions;
    }

    /**
     * @param mixed $definition
     *
     * @phpstan-assert-if-true array{mixed, array<mixed>} $definition
     */
    private function isDefinitionWithParams($definition): bool
    {
        return is_array($definition)
            && count($definition) === 2
            && array_values($definition) === $definition
            && is_array($definition[1]);
    }

    /**
     * @param array<mixed> $definitions
     * @param array<string, true> $visited
     */
    private function resolveNamedType(string $name, array $definitions, array $visited): ?Type
    {
        $classType = $this->configValueTypeResolver->resolveClassType($name);
        if ($classType !== null || !array_key_exists($name, $definitions)) {
            return $classType;
        }

        return $this->resolveDefinitionType($name, $definitions, $visited);
    }

    /**
     * Follows `Container::get()`, which passes the config on to the definition of the name.
     *
     * @param array<mixed> $objectConfig
     * @param array<mixed> $definitions
     * @param array<string, true> $visited
     *
     * @return array<mixed>|null
     */
    private function resolveNamedConfig(string $name, array $objectConfig, array $definitions, array $visited): ?array
    {
        $definition = $definitions[$name] ?? null;
        if ($this->isDefinitionWithParams($definition)) {
            // The constructor may take the config from the parameters
            if ($definition[1] !== []) {
                return null;
            }

            $definition = $definition[0];
        }

        // The closure decides itself whether to use the config
        if ($definition instanceof Closure) {
            return $this->closureObjectConfigResolver->resolve($definition, $objectConfig);
        }

        if ($this->isCallableDefinition($definition)) {
            return null;
        }

        $class = $this->resolveDefinitionClass($name, $definition);
        if ($class === null || isset($visited[$name])) {
            return null;
        }

        if (is_array($definition)) {
            unset($definition['class'], $definition['__class']);
            $objectConfig = array_merge($definition, $objectConfig);
        }

        if ($class === $name) {
            $objectConfig['class'] = $class;

            return $objectConfig;
        }

        $visited[$name] = true;

        return $this->resolveNamedConfig($class, $objectConfig, $definitions, $visited);
    }

    /**
     * @param array<mixed> $definitions
     * @param array<string, true> $visited
     */
    private function resolveDefinitionType(string $id, array $definitions, array $visited): ?Type
    {
        $definition = $definitions[$id];
        if ($this->isDefinitionWithParams($definition)) {
            $definition = $definition[0];
        }

        if ($this->isCallableDefinition($definition)) {
            return $this->resolveCallableType($definition);
        }

        // An `Instance` refers to another definition, while any other object is the instance itself
        if (is_object($definition) && !$definition instanceof Instance) {
            return $this->configValueTypeResolver->resolveClassType(get_class($definition));
        }

        $class = $this->resolveDefinitionClass($id, $definition);
        if ($class === null || $class === $id || isset($visited[$id])) {
            return null;
        }

        $visited[$id] = true;

        return $this->resolveNamedType($class, $definitions, $visited);
    }

    /**
     * @param mixed $definition
     */
    private function resolveDefinitionClass(string $id, $definition): ?string
    {
        if (in_array($definition, [null, '', []], true)) {
            return $id;
        }

        if (is_string($definition)) {
            return $definition;
        }

        if ($definition instanceof Instance) {
            return $definition->id;
        }

        if (!is_array($definition)) {
            return null;
        }

        // `Container::normalizeDefinition()` takes `class` over `__class`, and an ID with a namespace as the class
        $class = $definition['class'] ?? $definition['__class'] ?? (strpos($id, '\\') === false ? null : $id);

        return is_string($class) ? $class : null;
    }

    /**
     * @param mixed $definition
     */
    private function isCallableDefinition($definition): bool
    {
        return !is_string($definition) && is_callable($definition, true);
    }

    /**
     * @param mixed $callable
     */
    private function resolveCallableType($callable): ?Type
    {
        if ($callable instanceof Closure) {
            return $this->configValueTypeResolver->resolveClosureReturnType($callable);
        }

        if (is_object($callable)) {
            return $this->configValueTypeResolver->resolveMethodReturnType(get_class($callable), '__invoke');
        }

        return is_array($callable) && is_callable($callable, true)
            ? $this->configValueTypeResolver->resolveMethodReturnType(
                is_object($callable[0]) ? get_class($callable[0]) : $callable[0],
                $callable[1]
            )
            : null;
    }
}
