<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Resolvers\DbConnectionComponentResolver;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\IntegerRangeType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use yii\base\BaseObject;
use yii\db\ActiveQuery;
use yii\db\Connection;

/**
 * Resolves how the DB connections of the application configs return the values they fetch, which depends on the driver,
 * the PDO attributes and the PHP version.
 *
 * `driverName` of a connection is `null` when it's unknown or differs between the configs. `areIntegersNative` and
 * `areFloatsNative` tell whether the connection returns them as `int` and `float` (yes) or as strings (no).
 *
 * @internal
 *
 * @phpstan-type DbConnection array{
 *     driverName: string|null,
 *     areIntegersNative: TrinaryLogic,
 *     areFloatsNative: TrinaryLogic,
 * }
 */
final class DbConnectionAnalyzer
{
    public const DRIVER_MYSQL = 'mysql';
    public const DRIVER_PGSQL = 'pgsql';

    /**
     * The values of the `PDO` constants, since PHPStan may run without the PDO extension.
     */
    private const PDO_ATTR_STRINGIFY_FETCHES = 17;
    private const PDO_ATTR_EMULATE_PREPARES = 20;

    private const DRIVER_SQLITE = 'sqlite';

    /** The config key of the handler that runs once the connection is open and its PDO attributes are set */
    private const CONFIG_KEY_AFTER_OPEN = 'on afterOpen';

    private const PROPERTY_MASTER_CONFIG = 'masterConfig';
    private const PROPERTY_MASTERS = 'masters';
    private const PROPERTY_SLAVE_CONFIG = 'slaveConfig';
    private const PROPERTY_SLAVES = 'slaves';

    private const PHP_VERSION_WITH_NATIVE_EMULATED_FETCHES = 80100;
    private const PHP_VERSION_WITH_NATIVE_PGSQL_FLOATS = 80400;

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
        'attributes',
        'dsn',
        'emulatePrepare',
        'enableSlaves',
        self::PROPERTY_MASTER_CONFIG,
        self::PROPERTY_MASTERS,
        'pdo',
        'pdoClass',
        self::PROPERTY_SLAVE_CONFIG,
        self::PROPERTY_SLAVES,
    ];

    /** @var list<string> the config keys that may change the PDO attributes in a way the config doesn't tell */
    private const OPAQUE_CONFIG_KEYS = [
        '__construct()',
        'pdo',
        'pdoClass',
    ];

    private ApplicationConfigAnalyzer $applicationConfigAnalyzer;

    private ContainerDefinitionAnalyzer $containerDefinitionAnalyzer;

    private DbConnectionComponentResolver $dbConnectionComponentResolver;

    private DbConnectionHandlerAnalyzer $dbConnectionHandlerAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(
        ApplicationConfigAnalyzer $applicationConfigAnalyzer,
        ContainerDefinitionAnalyzer $containerDefinitionAnalyzer,
        DbConnectionComponentResolver $dbConnectionComponentResolver,
        DbConnectionHandlerAnalyzer $dbConnectionHandlerAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer
    ) {
        $this->applicationConfigAnalyzer = $applicationConfigAnalyzer;
        $this->containerDefinitionAnalyzer = $containerDefinitionAnalyzer;
        $this->dbConnectionComponentResolver = $dbConnectionComponentResolver;
        $this->dbConnectionHandlerAnalyzer = $dbConnectionHandlerAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    /**
     * Whether the connection that a call like `count()` runs the `ActiveQuery` on returns integers as `int` (yes) or as
     * strings (no), or `null` as for `resolveConnection()`.
     *
     * @param list<string> $queryMethods the methods through which the call runs the query
     */
    public function areIntegersNative(
        MethodCall $methodCall,
        int $dbArgPosition,
        array $queryMethods,
        Scope $scope
    ): ?TrinaryLogic {
        $connection = $this->resolveConnection($methodCall, $dbArgPosition, $queryMethods, $scope);

        return $connection === null ? null : $connection['areIntegersNative'];
    }

    /**
     * Resolves the connection that a call like `count()` runs the `ActiveQuery` on under the configs for the code in the
     * scope's file. Its facts are maybe when the connection is unknown, or the configs don't tell or differ.
     *
     * @param list<string> $queryMethods the methods through which the call runs the query
     * @param Type|null $modelQueryType the type of the query that tells the model, when the query of the call itself no
     * longer does, e.g. after `asArray()`
     *
     * @return DbConnection|null `null` when the query may be of several classes or its class overrides these methods,
     * so that the call may return anything
     */
    public function resolveConnection(
        MethodCall $methodCall,
        int $dbArgPosition,
        array $queryMethods,
        Scope $scope,
        ?Type $modelQueryType = null
    ): ?array {
        $queryType = $scope->getType($methodCall->var);
        $queryClass = $this->expressionTypeAnalyzer->getSingleClassReflectionOfType($queryType, ActiveQuery::class);
        if ($queryClass === null) {
            return null;
        }

        if (!$this->expressionTypeAnalyzer->hasMethodsOf($queryClass, ActiveQuery::class, $queryMethods)) {
            return null;
        }

        $componentIds = $this->dbConnectionComponentResolver->resolveQueryCall(
            $methodCall,
            $dbArgPosition,
            $modelQueryType ?? $queryType,
            $scope
        );

        $connections = [];
        foreach ($componentIds as $componentId) {
            $connections[] = $this->resolveComponentId($componentId, $scope);
        }

        return $this->mergeConnections($connections);
    }

    /**
     * Resolves the connection that `getDb()` of the model returns, like `resolveConnection()`.
     *
     * @return DbConnection
     */
    public function resolveModelConnection(ClassReflection $modelClass, Scope $scope): array
    {
        $componentId = $this->dbConnectionComponentResolver->resolveModel($modelClass, $scope);

        return $this->resolveComponentId($componentId, $scope);
    }

    /**
     * @return DbConnection
     */
    private function resolveComponentId(?string $componentId, Scope $scope): array
    {
        if ($componentId === null) {
            return $this->createConnection(null, TrinaryLogic::createMaybe());
        }

        $connections = [];
        foreach ($this->applicationConfigAnalyzer->findComponentConfigs($componentId, $scope) as $componentConfig) {
            $connections[] = $this->resolveComponent(
                $componentConfig['objectConfig'],
                $componentConfig['applicationConfig'],
                $scope
            );
        }

        return $this->mergeConnections($connections);
    }

    /**
     * @param array<mixed>|null $config
     * @param array<mixed> $applicationConfig
     *
     * @return DbConnection
     */
    private function resolveComponent(?array $config, array $applicationConfig, Scope $scope): array
    {
        // A query reads from a slave, or from the master when it runs in a transaction or no slave is available
        $connections = [$this->resolveServer($config, $applicationConfig, $scope)];
        if ($config !== null && (bool) ($config['enableSlaves'] ?? true)) {
            $slaveConfigs = $this->getPoolConfigs(
                $config,
                self::PROPERTY_SLAVES,
                self::PROPERTY_SLAVE_CONFIG,
                $applicationConfig
            );

            foreach ($slaveConfigs as $slaveConfig) {
                $connections[] = $this->resolveServer($slaveConfig, $applicationConfig, $scope);
            }
        }

        return $this->mergeConnections($connections);
    }

    /**
     * Resolves the PDO instance that `Connection::open()` creates, by itself or through one of the masters.
     *
     * @param array<mixed>|null $config
     * @param array<mixed> $applicationConfig
     *
     * @return DbConnection
     */
    private function resolveServer(
        ?array $config,
        array $applicationConfig,
        Scope $scope,
        bool $isMaster = false
    ): array {
        if ($config === null || !$this->isTransparent($config, $scope)) {
            return $this->createConnection(null, TrinaryLogic::createMaybe());
        }

        $masterConfigs = $this->getPoolConfigs(
            $config,
            self::PROPERTY_MASTERS,
            self::PROPERTY_MASTER_CONFIG,
            $applicationConfig
        );

        if ($masterConfigs === []) {
            return $this->resolvePdo($config, $scope->getPhpVersion()->getType());
        }

        // Masters that a container definition gives to every connection have the same masters themselves, without end
        if ($isMaster) {
            return $this->createConnection(null, TrinaryLogic::createMaybe());
        }

        $connections = [];
        foreach ($masterConfigs as $masterConfig) {
            $connections[] = $this->resolveServer($masterConfig, $applicationConfig, $scope, true);
        }

        return $this->mergeConnections($connections);
    }

    /**
     * @param array<mixed> $config
     *
     * @return DbConnection
     */
    private function resolvePdo(array $config, Type $phpVersionType): array
    {
        $attributes = $config['attributes'] ?? null;
        $attributes = is_array($attributes) ? $attributes : [];
        $driverName = $this->resolveDriverName($config);

        // PDO itself converts the values, whatever the driver
        if ((bool) ($attributes[self::PDO_ATTR_STRINGIFY_FETCHES] ?? false)) {
            return $this->createConnection($driverName, TrinaryLogic::createNo());
        }

        switch ($driverName) {
            case self::DRIVER_PGSQL:
                return $this->createConnection(
                    $driverName,
                    TrinaryLogic::createYes(),
                    $this->isPhpVersionSince(self::PHP_VERSION_WITH_NATIVE_PGSQL_FLOATS, $phpVersionType)
                );
            case self::DRIVER_SQLITE:
                // Returns strings before PHP 8.1, and since then `Connection::initConnection()` keeps it that way
                return $this->createConnection($driverName, TrinaryLogic::createNo());
            case self::DRIVER_MYSQL:
                return $this->createConnection($driverName, $this->checkMysql($config, $attributes, $phpVersionType));
            default:
                return $this->createConnection($driverName, TrinaryLogic::createMaybe());
        }
    }

    /**
     * Whether MySQL returns numbers in their own types.
     *
     * @param array<mixed> $config
     * @param array<mixed> $attributes
     */
    private function checkMysql(array $config, array $attributes, Type $phpVersionType): TrinaryLogic
    {
        // `Connection::$emulatePrepare` overrides the attribute, and the driver emulates by default
        $isEmulated = (bool) ($config['emulatePrepare'] ?? $attributes[self::PDO_ATTR_EMULATE_PREPARES] ?? true);

        // Emulated prepares return strings before PHP 8.1
        return $isEmulated
            ? $this->isPhpVersionSince(self::PHP_VERSION_WITH_NATIVE_EMULATED_FETCHES, $phpVersionType)
            : TrinaryLogic::createYes();
    }

    private function isPhpVersionSince(int $version, Type $phpVersionType): TrinaryLogic
    {
        return IntegerRangeType::fromInterval($version, null)->isSuperTypeOf($phpVersionType)->result;
    }

    /**
     * @param TrinaryLogic|null $areFloatsNative the same as for integers by default
     *
     * @return DbConnection
     */
    private function createConnection(
        ?string $driverName,
        TrinaryLogic $areIntegersNative,
        ?TrinaryLogic $areFloatsNative = null
    ): array {
        return [
            'driverName' => $driverName,
            'areIntegersNative' => $areIntegersNative,
            'areFloatsNative' => $areFloatsNative ?? $areIntegersNative,
        ];
    }

    /**
     * Returns what all the connections have in common.
     *
     * @param list<DbConnection> $connections
     *
     * @return DbConnection
     */
    private function mergeConnections(array $connections): array
    {
        if ($connections === []) {
            return $this->createConnection(null, TrinaryLogic::createMaybe());
        }

        $driverNames = array_unique(array_column($connections, 'driverName'));

        return $this->createConnection(
            count($driverNames) === 1 ? $connections[0]['driverName'] : null,
            TrinaryLogic::extremeIdentity(...array_column($connections, 'areIntegersNative')),
            TrinaryLogic::extremeIdentity(...array_column($connections, 'areFloatsNative'))
        );
    }

    /**
     * @param array<mixed> $config
     */
    private function resolveDriverName(array $config): ?string
    {
        // Not a string e.g. when it comes from an environment variable that isn't set during the analysis
        $dsn = $config['dsn'] ?? null;
        if (!is_string($dsn)) {
            return null;
        }

        $dsnDriverName = strtolower(explode(':', $dsn, 2)[0]);
        $driverName = $config['driverName'] ?? $dsnDriverName;

        // PDO goes by the DSN and Yii by the driver name, so it takes both to know the attributes
        return is_string($driverName) && strtolower($driverName) === $dsnDriverName ? $dsnDriverName : null;
    }

    /**
     * Whether the config tells the PDO attributes of the connection, i.e. no other code may change them.
     *
     * @param array<mixed> $config
     */
    private function isTransparent(array $config, Scope $scope): bool
    {
        foreach (self::OPAQUE_CONFIG_KEYS as $key) {
            if (isset($config[$key])) {
                return false;
            }
        }

        if ($this->hasUnknownValues($config)) {
            return false;
        }

        $handler = $config[self::CONFIG_KEY_AFTER_OPEN] ?? null;
        if ($handler !== null && $this->dbConnectionHandlerAnalyzer->canChangePdoAttributes($handler, $scope)) {
            return false;
        }

        $class = $this->containerDefinitionAnalyzer->findConfigClassName($config);
        $classReflection = $class === null ? null : (new ObjectType($class))->getClassReflection();

        return $classReflection !== null && $this->hasBaseInitialization($classReflection);
    }

    /**
     * Whether the closure that creates the connection doesn't tell a value that matters, which is an `Expr` then.
     *
     * @param array<mixed> $config
     */
    private function hasUnknownValues(array $config): bool
    {
        foreach (self::CONNECTION_PROPERTIES as $propertyName) {
            if (($config[$propertyName] ?? null) instanceof Expr) {
                return true;
            }
        }

        $attributes = $config['attributes'] ?? null;
        if (!is_array($attributes)) {
            return false;
        }

        foreach ([self::PDO_ATTR_STRINGIFY_FETCHES, self::PDO_ATTR_EMULATE_PREPARES] as $attribute) {
            if (($attributes[$attribute] ?? null) instanceof Expr) {
                return true;
            }
        }

        return false;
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
     * Returns the configs of the masters or slaves the way `Connection::openFromPool()` builds them, with `null` for a
     * server whose config can't be told.
     *
     * @param array<mixed> $config
     * @param array<mixed> $applicationConfig
     *
     * @return list<array<mixed>|null>
     */
    private function getPoolConfigs(
        array $config,
        string $poolKey,
        string $sharedConfigKey,
        array $applicationConfig
    ): array {
        $pool = $config[$poolKey] ?? null;
        if (!is_array($pool)) {
            return [];
        }

        $sharedConfig = $config[$sharedConfigKey] ?? null;
        $sharedConfig = is_array($sharedConfig) ? $sharedConfig : [];
        $sharedConfig['class'] ??= $this->containerDefinitionAnalyzer->findConfigClassName($config);

        $serverConfigs = [];
        foreach ($pool as $serverConfig) {
            $serverConfigs[] = is_array($serverConfig)
                ? $this->containerDefinitionAnalyzer->resolveObjectConfig(
                    array_merge($sharedConfig, $serverConfig),
                    $applicationConfig
                )
                : null;
        }

        return $serverConfigs;
    }
}
