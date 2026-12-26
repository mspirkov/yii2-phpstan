<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use Closure;
use MSpirkov\Yii2\PHPStan\Providers\ApplicationConfigProvider;
use MSpirkov\Yii2\PHPStan\Resolvers\ConfigValueTypeResolver;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use yii\base\Module;
use yii\web\IdentityInterface;
use yii\web\User;

/**
 * Resolves the types of the components, modules and `params` of the application from the `applicationConfigs` that
 * apply to the code in a file, with the `params` keys that `dynamicApplicationParams` adds. Such a type is `null` when
 * no config applies or one of them can't resolve it.
 *
 * @internal
 */
final class ApplicationConfigAnalyzer
{
    private const USER_COMPONENT_ID = 'user';

    /** @var list<array{key: string, type: string, optional?: bool}> */
    private array $dynamicParams;

    private ApplicationConfigProvider $applicationConfigProvider;

    private ContainerDefinitionAnalyzer $containerDefinitionAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ConfigValueTypeResolver $configValueTypeResolver;

    private TypeStringResolver $typeStringResolver;

    /** @var list<array{key: ConstantStringType, type: Type, optional: bool}>|null */
    private ?array $resolvedDynamicParams = null;

    /**
     * @param list<array{key: string, type: string, optional?: bool}> $dynamicParams
     */
    public function __construct(
        array $dynamicParams,
        ApplicationConfigProvider $applicationConfigProvider,
        ContainerDefinitionAnalyzer $containerDefinitionAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ConfigValueTypeResolver $configValueTypeResolver,
        TypeStringResolver $typeStringResolver
    ) {
        $this->dynamicParams = $dynamicParams;
        $this->applicationConfigProvider = $applicationConfigProvider;
        $this->containerDefinitionAnalyzer = $containerDefinitionAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->configValueTypeResolver = $configValueTypeResolver;
        $this->typeStringResolver = $typeStringResolver;
    }

    public function resolveComponentType(string $id, Scope $scope): ?Type
    {
        return $this->resolveInScope(
            $scope,
            fn(array $config): ?Type => $this->resolveConfigComponentType($id, $config)
        );
    }

    /**
     * Returns the union of the component's types in all configs that define it, with `object` for a definition that
     * can't be resolved, or `null` when no config defines it.
     */
    public function resolveComponentTypeAcrossConfigs(string $id): ?Type
    {
        $types = [];
        foreach ($this->applicationConfigProvider->getConfigs() as $config) {
            // `isset()` leaves out a component set to `null`, which `ServiceLocator::set()` removes
            if (isset($this->getComponents($config)[$id])) {
                $types[] = $this->resolveConfigComponentType($id, $config) ?? new ObjectWithoutClassType();
            }
        }

        return $types === [] ? null : TypeCombinator::union(...$types);
    }

    /**
     * Returns the config array of the component in each of the configs for the code in the scope's file, with `null`
     * when it isn't an array or the container adds its own config for the class.
     *
     * @return list<array<mixed>|null>
     */
    public function findComponentConfigs(string $id, Scope $scope): array
    {
        $componentConfigs = [];
        foreach ($this->applicationConfigProvider->findConfigs($scope->getFile()) as $config) {
            $definition = $this->getComponents($config)[$id] ?? null;
            if (!is_array($definition)) {
                $componentConfigs[] = null;

                continue;
            }

            $class = $this->containerDefinitionAnalyzer->findConfigClassName($definition);
            $isComplete = $class !== null && !$this->containerDefinitionAnalyzer->hasDefinition($class, $config);

            $componentConfigs[] = $isComplete ? $definition : null;
        }

        return $componentConfigs;
    }

    /**
     * @param string $id A module ID or an ID path of a nested module, e.g. `admin/content`
     */
    public function resolveModuleType(string $id, Scope $scope): ?Type
    {
        return $this->resolveInScope(
            $scope,
            fn(array $config): ?Type => $this->resolveConfigModuleType($id, $config)
        );
    }

    /**
     * Resolves `params` or a component of the application from the config.
     */
    public function resolveApplicationPropertyType(string $name, Scope $scope): ?Type
    {
        return $name === 'params' ? $this->resolveParamsType($scope) : $this->resolveComponentType($name, $scope);
    }

    /**
     * Keeps what the declared property type knows beyond the configured class, e.g. the identity class of
     * `yii\web\User<TIdentity>` from `yiiAppTypes`. A configured class unrelated to the declared type wins.
     */
    public function narrowToDeclaredPropertyType(Type $type, Type $applicationType, string $name, Scope $scope): Type
    {
        $property = $scope->getInstancePropertyReflection($applicationType, $name);

        return $this->expressionTypeAnalyzer->narrowIfCompatible(
            $type,
            $property !== null ? $property->getReadableType() : new MixedType()
        );
    }

    public function resolveParamsType(Scope $scope): ?Type
    {
        return $this->resolveInScope($scope, function (array $config): ?Type {
            $params = $config['params'] ?? null;
            if (!is_array($params)) {
                return null;
            }

            return $this->addDynamicParams($this->configValueTypeResolver->resolveValueType($params));
        });
    }

    /**
     * Adds the keys that the code sets at runtime to the array shape of the params of one config. A key the config
     * sets as well takes the configured type, or with `optional` the union of both types and stays required.
     */
    private function addDynamicParams(Type $paramsType): Type
    {
        $dynamicParams = $this->getDynamicParams();
        if ($dynamicParams === []) {
            return $paramsType;
        }

        $constantArrays = $paramsType->getConstantArrays();

        // Only a shape takes the keys: empty params resolve to `array`, which already takes any key
        if (count($constantArrays) !== 1) {
            return $paramsType;
        }

        $builder = ConstantArrayTypeBuilder::createFromConstantArray($constantArrays[0]);
        foreach ($dynamicParams as $dynamicParam) {
            $builder->setOffsetValueType($dynamicParam['key'], $dynamicParam['type'], $dynamicParam['optional']);
        }

        return $builder->getArray();
    }

    /**
     * Resolves the types on first use rather than in the constructor: PHPStan also creates this analyzer in the stub
     * validation container, whose reflection only knows the stub files.
     *
     * @return list<array{key: ConstantStringType, type: Type, optional: bool}>
     */
    private function getDynamicParams(): array
    {
        if ($this->resolvedDynamicParams === null) {
            $this->resolvedDynamicParams = array_map(
                fn(array $dynamicParam): array => [
                    'key' => new ConstantStringType($dynamicParam['key']),
                    'type' => $this->typeStringResolver->resolve($dynamicParam['type']),
                    'optional' => $dynamicParam['optional'] ?? false,
                ],
                $this->dynamicParams
            );
        }

        return $this->resolvedDynamicParams;
    }

    /**
     * @param callable(array<mixed>): ?Type $resolve
     */
    private function resolveInScope(Scope $scope, callable $resolve): ?Type
    {
        // The code may run under any of the configs, so each of them has to resolve the type
        $types = [];
        foreach ($this->applicationConfigProvider->findConfigs($scope->getFile()) as $config) {
            $type = $resolve($config);
            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return $types === [] ? null : TypeCombinator::union(...$types);
    }

    /**
     * @param array<mixed> $config
     */
    private function resolveConfigComponentType(string $id, array $config): ?Type
    {
        $definition = $this->getComponents($config)[$id] ?? null;

        // An object other than a closure is the component itself, as in `ServiceLocator::get()`
        if (is_object($definition) && !$definition instanceof Closure) {
            return $this->configValueTypeResolver->resolveClassType(get_class($definition));
        }

        if ($definition === null) {
            return null;
        }

        // `yii\web\Application` gives its core `user` component the `yii\web\User` class when the config doesn't
        if ($id === self::USER_COMPONENT_ID && is_array($definition) && !isset($definition['class'])) {
            $definition['class'] = User::class;
        }

        $type = $this->containerDefinitionAnalyzer->resolveYiiCreateObjectType($definition, $config);
        if ($type === null || !(new ObjectType(User::class))->isSuperTypeOf($type)->yes()) {
            return $type;
        }

        $identityType = $this->resolveIdentityType($definition);
        if ($identityType === null) {
            return $type;
        }

        return TypeCombinator::intersect($type, new GenericObjectType(User::class, [$identityType]));
    }

    /**
     * @param mixed $definition
     */
    private function resolveIdentityType($definition): ?Type
    {
        $identityClass = is_array($definition) ? $definition['identityClass'] ?? null : null;
        if (!is_string($identityClass)) {
            return null;
        }

        $identityType = $this->configValueTypeResolver->resolveClassType($identityClass);
        if ($identityType === null) {
            return null;
        }

        return (new ObjectType(IdentityInterface::class))->isSuperTypeOf($identityType)->yes() ? $identityType : null;
    }

    /**
     * @param array<mixed> $config
     */
    private function resolveConfigModuleType(string $id, array $config): ?Type
    {
        $definition = $config;
        foreach (explode('/', $id) as $childId) {
            $definition = $this->getModules($definition)[$childId] ?? null;
        }

        $type = $definition instanceof Module
            ? $this->configValueTypeResolver->resolveClassType(get_class($definition))
            : $this->containerDefinitionAnalyzer->resolveYiiCreateObjectType($definition, $config);

        return $type !== null && (new ObjectType(Module::class))->isSuperTypeOf($type)->yes() ? $type : null;
    }

    /**
     * @param mixed $config An application config or a module definition
     *
     * @return array<mixed>
     */
    private function getModules($config): array
    {
        $modules = is_array($config) ? $config['modules'] ?? null : null;

        return is_array($modules) ? $modules : [];
    }

    /**
     * @param array<mixed> $config
     *
     * @return array<mixed>
     */
    private function getComponents(array $config): array
    {
        $components = $config['components'] ?? null;

        return is_array($components) ? $components : [];
    }
}
