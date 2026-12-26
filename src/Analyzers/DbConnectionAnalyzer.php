<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\IntegerRangeType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use yii\base\BaseObject;
use yii\db\Connection;

/**
 * Resolves how the DB connections of the application configs return the values they fetch, which depends on the driver,
 * the PDO attributes and the PHP version.
 *
 * @internal
 */
final class DbConnectionAnalyzer
{
    /**
     * The values of the `PDO` constants, since PHPStan may run without the PDO extension.
     */
    private const PDO_ATTR_STRINGIFY_FETCHES = 17;
    private const PDO_ATTR_EMULATE_PREPARES = 20;

    private const DRIVER_MYSQL = 'mysql';
    private const DRIVER_PGSQL = 'pgsql';
    private const DRIVER_SQLITE = 'sqlite';

    private const CLASS_KEY = 'class';

    private const PROPERTY_ATTRIBUTES = 'attributes';
    private const PROPERTY_DRIVER_NAME = 'driverName';
    private const PROPERTY_DSN = 'dsn';
    private const PROPERTY_EMULATE_PREPARE = 'emulatePrepare';
    private const PROPERTY_ENABLE_SLAVES = 'enableSlaves';
    private const PROPERTY_MASTER_CONFIG = 'masterConfig';
    private const PROPERTY_MASTERS = 'masters';
    private const PROPERTY_PDO = 'pdo';
    private const PROPERTY_PDO_CLASS = 'pdoClass';
    private const PROPERTY_SLAVE_CONFIG = 'slaveConfig';
    private const PROPERTY_SLAVES = 'slaves';

    private const PHP_VERSION_WITH_NATIVE_EMULATED_FETCHES = 80100;

    /** @var list<string> the methods that open a connection and set its PDO attributes */
    private const CONNECTION_METHODS = [
        'createPdoInstance',
        'getSlavePdo',
        'initConnection',
        'open',
    ];

    /** @var list<string> the methods that may set the properties of a connection */
    private const INITIALIZATION_METHODS = ['__construct', 'init'];

    /** @var list<string> the properties read from the config, whose defaults a subclass may change */
    private const CONNECTION_PROPERTIES = [
        self::PROPERTY_ATTRIBUTES,
        self::PROPERTY_DSN,
        self::PROPERTY_EMULATE_PREPARE,
        self::PROPERTY_ENABLE_SLAVES,
        self::PROPERTY_MASTER_CONFIG,
        self::PROPERTY_MASTERS,
        self::PROPERTY_PDO,
        self::PROPERTY_PDO_CLASS,
        self::PROPERTY_SLAVE_CONFIG,
        self::PROPERTY_SLAVES,
    ];

    /** @var list<string> the config keys that may change the PDO attributes in a way the config doesn't tell */
    private const OPAQUE_CONFIG_KEYS = [
        '__construct()',
        'on afterOpen',
        self::PROPERTY_PDO,
        self::PROPERTY_PDO_CLASS,
    ];

    private ApplicationConfigAnalyzer $applicationConfigAnalyzer;

    private ContainerDefinitionAnalyzer $containerDefinitionAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ApplicationConfigAnalyzer $applicationConfigAnalyzer,
        ContainerDefinitionAnalyzer $containerDefinitionAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->applicationConfigAnalyzer = $applicationConfigAnalyzer;
        $this->containerDefinitionAnalyzer = $containerDefinitionAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    /**
     * Whether the connection components return integers as `int` (yes) or as strings (no) under the configs for the code
     * in the scope's file. Maybe when a component is unknown, or the configs don't tell or differ.
     *
     * @param list<string|null> $componentIds with `null` for an unknown component
     */
    public function areIntegersNative(array $componentIds, Scope $scope): TrinaryLogic
    {
        $results = [];
        foreach ($componentIds as $componentId) {
            $results[] = $componentId === null
                ? TrinaryLogic::createMaybe()
                : $this->checkComponentId($componentId, $scope);
        }

        return $results === [] ? TrinaryLogic::createMaybe() : TrinaryLogic::extremeIdentity(...$results);
    }

    private function checkComponentId(string $componentId, Scope $scope): TrinaryLogic
    {
        $phpVersionType = $scope->getPhpVersion()->getType();

        $results = [];
        foreach ($this->applicationConfigAnalyzer->findComponentConfigs($componentId, $scope) as $config) {
            $results[] = $config === null
                ? TrinaryLogic::createMaybe()
                : $this->checkComponent($config, $phpVersionType);
        }

        return $results === [] ? TrinaryLogic::createMaybe() : TrinaryLogic::extremeIdentity(...$results);
    }

    /**
     * @param array<mixed> $config
     */
    private function checkComponent(array $config, Type $phpVersionType): TrinaryLogic
    {
        // A query reads from a slave, or from the master when it runs in a transaction or no slave is available
        $results = [$this->checkConnection($config, $phpVersionType)];
        if ((bool) ($config[self::PROPERTY_ENABLE_SLAVES] ?? true)) {
            $slaveConfigs = $this->getPoolConfigs($config, self::PROPERTY_SLAVES, self::PROPERTY_SLAVE_CONFIG);
            foreach ($slaveConfigs as $slaveConfig) {
                $results[] = $this->checkConnection($slaveConfig, $phpVersionType);
            }
        }

        return TrinaryLogic::extremeIdentity(...$results);
    }

    /**
     * Checks the PDO instance that `Connection::open()` creates, by itself or through one of the masters.
     *
     * @param array<mixed> $config
     */
    private function checkConnection(array $config, Type $phpVersionType): TrinaryLogic
    {
        if (!$this->isTransparent($config)) {
            return TrinaryLogic::createMaybe();
        }

        $results = [];
        $masterConfigs = $this->getPoolConfigs($config, self::PROPERTY_MASTERS, self::PROPERTY_MASTER_CONFIG);
        foreach ($masterConfigs as $masterConfig) {
            $results[] = $this->checkConnection($masterConfig, $phpVersionType);
        }

        return $results === []
            ? $this->checkPdo($config, $phpVersionType)
            : TrinaryLogic::extremeIdentity(...$results);
    }

    /**
     * @param array<mixed> $config
     */
    private function checkPdo(array $config, Type $phpVersionType): TrinaryLogic
    {
        $attributes = $config[self::PROPERTY_ATTRIBUTES] ?? null;
        $attributes = is_array($attributes) ? $attributes : [];

        // PDO itself converts the values, whatever the driver
        if ((bool) ($attributes[self::PDO_ATTR_STRINGIFY_FETCHES] ?? false)) {
            return TrinaryLogic::createNo();
        }

        switch ($this->resolveDriverName($config)) {
            case self::DRIVER_PGSQL:
                return TrinaryLogic::createYes();
            case self::DRIVER_SQLITE:
                // Returns strings before PHP 8.1, and since then `Connection::initConnection()` keeps it that way
                return TrinaryLogic::createNo();
            case self::DRIVER_MYSQL:
                return $this->checkMysql($config, $attributes, $phpVersionType);
            default:
                return TrinaryLogic::createMaybe();
        }
    }

    /**
     * @param array<mixed> $config
     * @param array<mixed> $attributes
     */
    private function checkMysql(array $config, array $attributes, Type $phpVersionType): TrinaryLogic
    {
        // `Connection::$emulatePrepare` overrides the attribute, and the driver emulates by default
        $isEmulated = $config[self::PROPERTY_EMULATE_PREPARE] ?? $attributes[self::PDO_ATTR_EMULATE_PREPARES] ?? true;
        if (!(bool) $isEmulated) {
            return TrinaryLogic::createYes();
        }

        // Emulated prepares return strings before PHP 8.1
        $nativeVersionType = IntegerRangeType::fromInterval(self::PHP_VERSION_WITH_NATIVE_EMULATED_FETCHES, null);

        return $nativeVersionType->isSuperTypeOf($phpVersionType)->result;
    }

    /**
     * @param array<mixed> $config
     */
    private function resolveDriverName(array $config): ?string
    {
        // Not a string e.g. when it comes from an environment variable that isn't set during the analysis
        $dsn = $config[self::PROPERTY_DSN] ?? null;
        if (!is_string($dsn)) {
            return null;
        }

        $dsnDriverName = strtolower(explode(':', $dsn, 2)[0]);
        $driverName = $config[self::PROPERTY_DRIVER_NAME] ?? $dsnDriverName;

        // PDO goes by the DSN and Yii by the driver name, so it takes both to know the attributes
        return is_string($driverName) && strtolower($driverName) === $dsnDriverName ? $dsnDriverName : null;
    }

    /**
     * Whether the config alone tells the PDO attributes of the connection.
     *
     * @param array<mixed> $config
     */
    private function isTransparent(array $config): bool
    {
        foreach (self::OPAQUE_CONFIG_KEYS as $key) {
            if (isset($config[$key])) {
                return false;
            }
        }

        $class = $this->containerDefinitionAnalyzer->findConfigClassName($config);
        $classReflection = $class === null ? null : (new ObjectType($class))->getClassReflection();

        return $classReflection !== null && $this->hasBaseInitialization($classReflection);
    }

    private function hasBaseInitialization(ClassReflection $classReflection): bool
    {
        $analyzer = $this->expressionTypeAnalyzer;
        if (!$analyzer->hasMethodsOf($classReflection, Connection::class, self::CONNECTION_METHODS)) {
            return false;
        }

        if (!$analyzer->hasMethodsOf($classReflection, BaseObject::class, self::INITIALIZATION_METHODS)) {
            return false;
        }

        foreach (self::CONNECTION_PROPERTIES as $propertyName) {
            $declaringClass = $classReflection->getNativeProperty($propertyName)->getDeclaringClass();
            if ($declaringClass->getName() !== Connection::class) {
                return false;
            }
        }

        return true;
    }

    /**
     * Returns the configs of the masters or slaves the way `Connection::openFromPool()` builds them, with an empty one
     * for a server whose config isn't an array.
     *
     * @param array<mixed> $config
     *
     * @return list<array<mixed>>
     */
    private function getPoolConfigs(array $config, string $poolKey, string $sharedConfigKey): array
    {
        $pool = $config[$poolKey] ?? null;
        if (!is_array($pool)) {
            return [];
        }

        $sharedConfig = $config[$sharedConfigKey] ?? null;
        $sharedConfig = is_array($sharedConfig) ? $sharedConfig : [];
        $sharedConfig[self::CLASS_KEY] ??= $this->containerDefinitionAnalyzer->findConfigClassName($config);

        return array_map(
            static fn($serverConfig): array => is_array($serverConfig) ? array_merge($sharedConfig, $serverConfig) : [],
            array_values($pool)
        );
    }
}
