<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Frontend\Adapter;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Cache\Frontend\Adapter\Symfony\MagentoDatabaseAdapter;
use Magento\Framework\Cache\Frontend\Adapter\Symfony\SlaveAwareRedis;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\FilesystemTagAdapter;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\GenericTagAdapter;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\RedisTagAdapter;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\TagAdapterInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Predis\Client as PredisClient;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Cache\Adapter\ApcuAdapter;
use Symfony\Component\Cache\Adapter\ChainAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\MemcachedAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Cache\Marshaller\DefaultMarshaller;

/**
 * Symfony cache adapter factory
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class SymfonyAdapterProvider implements ResetAfterRequestInterface
{
    /**
     * @var Filesystem
     */
    private Filesystem $filesystem;

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    public const REDIS_MAX_LIFETIME = 2592000;
    public const REDIS_DEFAULT_CONNECT_TIMEOUT = 2.5;
    public const REDIS_DEFAULT_CONNECT_RETRIES = 1;

    /**
     * @var SerializerInterface
     */
    private SerializerInterface $serializer;

    /**
     * @var array<string, mixed>
     */
    private array $connectionPool = [];

    /**
     * Tracks the PID owning pooled connections to detect forks and reset inherited sockets.
     * Ensures child processes reconnect independently, preventing Redis/Valkey protocol corruption.
     *
     * @var int|null
     */
    private ?int $poolPid = null;

    /**
     * Cached adapter type mappings (lowercase => canonical)
     *
     * @var array<string, string>
     */
    private array $adapterTypeMap = [
        // Redis backends
        'redis' => 'redis',

        // Valkey backends
        'valkey' => 'redis',

        // Memcached backends
        'memcached' => 'memcached',
        'libmemcached' => 'memcached',

        // File backends
        'file' => 'filesystem',

        // Database backend
        'database' => 'database',

        // APCu backends
        'apc' => 'apcu',
        'apcu' => 'apcu',

        // Two-level cache
        'two_levels' => 'twolevel',
        'twolevel' => 'twolevel',
    ];

    /**
     * @param Filesystem $filesystem
     * @param ResourceConnection $resource
     * @param SerializerInterface $serializer Magento serializer
     */
    public function __construct(
        Filesystem $filesystem,
        ResourceConnection $resource,
        SerializerInterface $serializer
    ) {
        $this->filesystem = $filesystem;
        $this->resource = $resource;
        $this->serializer = $serializer;
    }

    /**
     * Reset state for Application Server (Swoole) request handling
     *
     * Called by ObjectManager::_resetState() between HTTP requests in Application Server mode.
     * Clears connection pool to prevent stale connections and state pollution across requests.
     *
     * @return void
     */
    public function _resetState(): void
    {
        $this->connectionPool = [];
        $this->poolPid = null;
    }

    /**
     * Drops inherited pooled connection references after a fork so child processes create their own connections.
     *
     * Avoids closing shared persistent sockets, preventing disruption to the parent process.
     *
     * @return void
     */
    private function resetPooledConnectionsOnFork(): void
    {
        $pid = getmypid();
        if ($this->poolPid !== $pid) {
            $this->connectionPool = [];
            $this->poolPid = $pid;
        }
    }

    /**
     * Resolve a configured backend type to the canonical Symfony adapter type
     *
     * Unknown backend types fall back to the filesystem adapter.
     *
     * @param string $backendType
     * @return string
     */
    private function resolveAdapterType(string $backendType): string
    {
        return $this->adapterTypeMap[strtolower($backendType)] ?? 'filesystem';
    }

    /**
     * Check whether the given backend type resolves to the filesystem adapter
     *
     * Only the filesystem adapter stores cache entries in a cache_dir on disk, so callers can use this
     * to decide whether a cache directory has to exist at all. Unknown backend types fall back to the
     * filesystem adapter in createAdapter(), so they are reported as file-based too.
     *
     * @param string $backendType
     * @return bool
     */
    public function isFilesystemBackend(string $backendType): bool
    {
        return $this->resolveAdapterType($backendType) === 'filesystem';
    }

    /**
     * Create Symfony cache adapter based on backend type and options
     *
     * @param string $backendType
     * @param array $backendOptions
     * @param string $namespace Cache namespace/prefix
     * @param int|null $defaultLifetime
     * @return CacheItemPoolInterface
     * @throws \Exception
     */
    public function createAdapter(
        string $backendType,
        array $backendOptions,
        string $namespace = '',
        ?int $defaultLifetime = null
    ): CacheItemPoolInterface {
        // Optimize: Use pre-built map instead of switch
        $resolvedType = $this->resolveAdapterType($backendType);

        // Create adapter based on resolved type. No fallback to filesystem: a backend (e.g. Redis)
        // outage propagates instead of silently degrading to var/cache, matching legacy fail-fast.
        $adapter = match ($resolvedType) {
            'redis' => $this->createRedisAdapter($backendOptions, $namespace, $defaultLifetime),
            'memcached' => $this->createMemcachedAdapter($backendOptions, $namespace, $defaultLifetime),
            'filesystem' => $this->createFilesystemAdapter($backendOptions, $namespace, $defaultLifetime),
            'database' => $this->createDatabaseAdapter($backendOptions, $namespace, $defaultLifetime),
            'apcu' => $this->createApcuAdapter($namespace, $defaultLifetime),
            'twolevel' => $this->createTwoLevelAdapter($backendOptions, $namespace, $defaultLifetime),
            default => $this->createFilesystemAdapter($backendOptions, $namespace, $defaultLifetime),
        };

        // Skip TagAwareAdapter for Redis/Filesystem (native tag support)
        if (in_array($resolvedType, ['redis', 'filesystem'], true)) {
            return $adapter;
        }

        return new TagAwareAdapter($adapter);
    }

    /**
     * Create appropriate tag adapter based on backend type
     *
     * @param string $backendType
     * @param CacheItemPoolInterface $cachePool
     * @param string $namespace
     * @param bool $isPageCache
     * @param array $backendOptions
     * @return TagAdapterInterface
     */
    public function createTagAdapter(
        string $backendType,
        CacheItemPoolInterface $cachePool,
        string $namespace = '',
        bool $isPageCache = false,
        array $backendOptions = []
    ): TagAdapterInterface {
        // Resolve backend type
        $resolvedType = $this->resolveAdapterType($backendType);

        // Check if Lua scripts are enabled (separate flags for different operations)
        $useLua = !empty($backendOptions['use_lua']) && $backendOptions['use_lua'] === '1';
        $useLuaOnGc = !empty($backendOptions['use_lua_on_gc']) && $backendOptions['use_lua_on_gc'] === '1';

        // Create appropriate tag adapter with fallback to GenericTagAdapter
        try {
            return match ($resolvedType) {
                'redis' => new RedisTagAdapter(
                    $cachePool,
                    $namespace,
                    $useLua,
                    $useLuaOnGc
                ),
                'filesystem' => new FilesystemTagAdapter(
                    $cachePool,
                    !empty($backendOptions['cache_dir']) ? $backendOptions['cache_dir'] : $this->getCacheDirectory()
                ),
                default => new GenericTagAdapter(
                    $cachePool,
                    $isPageCache
                ),
            };
        } catch (\Exception $e) {
            // Fallback to GenericTagAdapter if specialized adapter creation fails
            return new GenericTagAdapter($cachePool, $isPageCache);
        }
    }

    /**
     * Get cache directory for filesystem operations
     *
     * @return string
     */
    private function getCacheDirectory(): string
    {
        // Use Magento's var/cache directory via Filesystem
        $cacheDir = $this->filesystem->getDirectoryRead(DirectoryList::CACHE);
        return $cacheDir->getAbsolutePath() . 'symfony';
    }

    /**
     * Create Redis cache adapter with automatic fallback support
     *
     * @param array $options Connection and configuration options
     * @param string $namespace Cache key namespace/prefix
     * @param int|null $defaultLifetime Default cache lifetime in seconds
     * @return AdapterInterface
     * @throws \RuntimeException If neither phpredis nor Predis is available
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    private function createRedisAdapter(
        array $options,
        string $namespace,
        ?int $defaultLifetime
    ): AdapterInterface {
        // Fork-safety: if this process forked since the pool was built (parallel indexers, queue
        // consumers), discard the inherited connections so we reconnect on our own socket.
        $this->resetPooledConnectionsOnFork();

        // Extract connection parameters (optimized with null coalescing)
        $host = $options['server'] ?? $options['host'] ?? '127.0.0.1';
        $port = (int)($options['port'] ?? 6379);
        $password = $options['password'] ?? null;
        $database = (int)($options['database'] ?? 0);

        // OPTIMIZATION: Auto-enable igbinary if available (2-3x faster serialization)
        $serializer = $options['serializer'] ?? null;
        if ($serializer === null && extension_loaded('igbinary')) {
            $serializer = 'igbinary';
        }

        // Persistent connection support (15-30% performance gain)
        $persistent = isset($options['persistent']) ? (bool)$options['persistent'] : true;  // Enable by default
        $persistentId = $options['persistent_id'] ?? null;

        // Connection tuning parameters with Zend-compatible defaults
        $timeout = isset($options['timeout'])
            ? (float)$options['timeout']
            : self::REDIS_DEFAULT_CONNECT_TIMEOUT;
        $readTimeout = isset($options['read_timeout']) ? (float)$options['read_timeout'] : null;
        $retryInterval = isset($options['retry_interval']) ? (int)$options['retry_interval'] : null;
        $connectRetries = isset($options['connect_retries'])
            ? (int)$options['connect_retries']
            : self::REDIS_DEFAULT_CONNECT_RETRIES;

        // Uses safe connection pooling for Predis and routes data reads to replicas
        // while keeping writes, tags, and EVAL on the master.
        $slaveSpecs = $this->parseSlaveOption($options['load_from_slave'] ?? null, $port, $database);
        // Legacy default: master participates in reads. master_write_only=1 => all reads to replicas.
        $masterWriteOnly = isset($options['master_write_only']) ? (bool)$options['master_write_only'] : false;
        // Legacy default (false): a replica miss is NOT retried on the master; =1 retries on miss.
        $retryReadsOnMaster = isset($options['retry_reads_on_master'])
            ? (bool)$options['retry_reads_on_master']
            : false;

        $usePhpRedis = extension_loaded('redis');
        // Pool entries must not mix connections with different lifecycle or timeout settings.
        $connectionKey = 'redis:' . hash('sha256', (string)json_encode([
            $host,
            $port,
            $database,
            $persistent,
            $persistentId,
            $timeout,
            $readTimeout,
        ]));
        // Keep replica-backed and plain connections to the same master in separate pool slots, so a
        // frontend that configures load_from_slave never reuses (or is reused as) a plain connection.
        if ($slaveSpecs) {
            $connectionKey .= ':slave=' . hash(
                'sha256',
                (string)json_encode([$slaveSpecs, $masterWriteOnly, $retryReadsOnMaster])
            );
        }

        if (!isset($this->connectionPool[$connectionKey])) {
            if ($usePhpRedis) {
                $master = $this->createPhpRedisConnection(
                    $host,
                    $port,
                    $password,
                    $database,
                    $persistent,
                    $persistentId,
                    $timeout,
                    $readTimeout,
                    $retryInterval,
                    $connectRetries,
                    $slaveSpecs ? SlaveAwareRedis::class : null
                );
                if ($slaveSpecs && $master instanceof SlaveAwareRedis) {
                    $master->setSlaves($this->createSlaveConnections(
                        $slaveSpecs,
                        $password,
                        $persistent,
                        $persistentId,
                        $timeout,
                        $readTimeout,
                        $retryInterval,
                        $connectRetries
                    ));
                    $master->setMasterWriteOnly($masterWriteOnly);
                    $master->setRetryReadsOnMaster($retryReadsOnMaster);
                }
                $this->connectionPool[$connectionKey] = $master;
            } elseif (class_exists(PredisClient::class)) {
                $this->connectionPool[$connectionKey] = $this->createOptimizedPredisConnection(
                    $host,
                    $port,
                    $password,
                    $database,
                    $persistent,
                    $persistentId,
                    $timeout,
                    $readTimeout,
                    $slaveSpecs,
                    $masterWriteOnly,
                    $retryReadsOnMaster
                );
            } else {
                throw new \RuntimeException(
                    'Redis cache requires either phpredis extension or predis/predis library. ' .
                    'Install phpredis extension (recommended) or run: composer require predis/predis'
                );
            }
        }

        // Set client name every time (even for pooled connections)
        if ($persistentId) {
            $this->setRedisClientName($this->connectionPool[$connectionKey], $persistentId);
        }

        // Create marshaller with igbinary support if configured
        $marshaller = $this->createMarshaller($serializer);

        return new RedisAdapter(
            $this->connectionPool[$connectionKey],
            $namespace,
            $defaultLifetime ?? 0,
            $marshaller
        );
    }

    /**
     * Create phpredis connection (native C extension)
     *
     * This is the recommended and fastest option for Redis connectivity.
     *
     * @param string $host
     * @param int $port
     * @param string|null $password
     * @param int $database
     * @param bool $persistent
     * @param string|null $persistentId
     * @param float|null $timeout
     * @param float|null $readTimeout
     * @param int|null $retryInterval
     * @param int|null $connectRetries
     * @param string|null $connectionClass
     * @return \Redis|\RedisCluster|\Relay\Relay
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    private function createPhpRedisConnection(
        string $host,
        int $port,
        ?string $password,
        int $database,
        bool $persistent,
        ?string $persistentId,
        ?float $timeout,
        ?float $readTimeout,
        ?int $retryInterval,
        ?int $connectRetries,
        ?string $connectionClass = null
    ) {
        // Build optimized DSN with all connection parameters
        $dsnParams = [];

        // Add persistent connection parameters
        if ($persistent) {
            $dsnParams[] = 'persistent=1';
            // Includes the current PID in `persistent_id` so each forked process uses its own persistent connection.
            // databases (e.g. default vs page_cache) never collapse onto one shared persistent socket.
            $forkSafePersistentId = ($persistentId ?? 'default') . ':' . $database . ':' . getmypid();
            $dsnParams[] = 'persistent_id=' . urlencode($forkSafePersistentId);
        }

        // Add connection timeout parameters
        if ($timeout !== null) {
            $dsnParams[] = 'timeout=' . $timeout;
        }

        if ($readTimeout !== null) {
            $dsnParams[] = 'read_timeout=' . $readTimeout;
        }

        // Add retry parameters
        if ($retryInterval !== null) {
            $dsnParams[] = 'retry_interval=' . $retryInterval;
        }

        if ($connectRetries !== null) {
            $dsnParams[] = 'connect_retries=' . $connectRetries;
        }

        // Build base DSN
        $baseDsn = $this->buildRedisBaseDsn($host, $port, $database, $password);

        // Append DSN parameters
        $dsn = $dsnParams ? $baseDsn . '?' . implode('&', $dsnParams) : $baseDsn;

        // Creates the connection through Symfony's factory, including normal setup
        // for custom connection classes such as read replicas.
        return $connectionClass !== null
            ? RedisAdapter::createConnection($dsn, ['class' => $connectionClass])
            : RedisAdapter::createConnection($dsn);
    }

    /**
     * Resolve a Unix socket path from a backend server value.
     *
     * @param string $host
     * @return string|null
     */
    private function resolveUnixSocketPath(string $host): ?string
    {
        $path = str_starts_with($host, 'unix://') ? substr($host, strlen('unix://')) : $host;
        return str_starts_with($path, '/') ? $path : null;
    }

    /**
     * Build a Redis DSN for a TCP host or Unix socket.
     *
     * @param string $host
     * @param int $port
     * @param int $database
     * @param string|null $password
     * @return string
     */
    private function buildRedisBaseDsn(
        string $host,
        int $port,
        int $database,
        ?string $password
    ): string {
        $socketPath = $this->resolveUnixSocketPath($host);
        if ($socketPath !== null) {
            $address = sprintf('%s/%d', $socketPath, $database);
            $encodedPassword = rawurlencode($password ?? '');
        } else {
            $address = sprintf('%s:%d/%d', $host, $port, $database);
            $encodedPassword = urlencode($password ?? '');
        }

        $auth = $password ? $encodedPassword . '@' : '';
        return 'redis://' . $auth . $address;
    }

    /**
     * Build Predis transport parameters for a TCP host or Unix socket.
     *
     * @param string $host
     * @param int $port
     * @param int $database
     * @param string|null $password
     * @return array
     */
    private function buildPredisConnectionParameters(
        string $host,
        int $port,
        int $database,
        ?string $password
    ): array {
        $socketPath = $this->resolveUnixSocketPath($host);
        $params = $socketPath !== null
            ? [
                'scheme' => 'unix',
                'path' => $socketPath,
                'database' => $database,
            ]
            : [
                'scheme' => 'tcp',
                'host' => $host,
                'port' => $port,
                'database' => $database,
            ];

        if ($password) {
            $params['password'] = $password;
        }

        return $params;
    }

    /**
     * Parse the load_from_slave option into a list of [host, port] replica targets.
     *
     * Accepts the legacy Cm Redis shapes: a "host" / "host:port" string, a single
     * ['server'=>, 'port'=>] array, or a list of those. Empty/unset => no replicas.
     *
     * @param mixed $option
     * @param int $defaultPort master port, used when a replica entry omits its port
     * @param int $defaultDatabase master db, used when a replica entry omits its database
     * @return array<int, array{0:string,1:int,2:int}>
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     */
    private function parseSlaveOption($option, int $defaultPort, int $defaultDatabase): array
    {
        if (empty($option)) {
            return [];
        }
        if (is_string($option)) {
            return [$this->splitHostPort($option, $defaultPort, $defaultDatabase)];
        }
        if (!is_array($option)) {
            return [];
        }
        // single slave: ['server' => ..., 'port' => ..., 'database' => ...]
        if (isset($option['server'])) {
            return [[
                (string)$option['server'],
                (int)($option['port'] ?? $defaultPort),
                (int)($option['database'] ?? $defaultDatabase),
            ]];
        }
        // list of slaves (strings and/or ['server'=>,'port'=>,'database'=>] arrays)
        $out = [];
        foreach ($option as $entry) {
            if (is_string($entry) && $entry !== '') {
                $out[] = $this->splitHostPort($entry, $defaultPort, $defaultDatabase);
            } elseif (is_array($entry) && isset($entry['server'])) {
                $out[] = [
                    (string)$entry['server'],
                    (int)($entry['port'] ?? $defaultPort),
                    (int)($entry['database'] ?? $defaultDatabase),
                ];
            }
        }
        return $out;
    }

    /**
     * Split "host" or "host:port" into [host, port, database].
     *
     * @param string $server
     * @param int $defaultPort
     * @param int $defaultDatabase
     * @return array{0:string,1:int,2:int}
     */
    private function splitHostPort(string $server, int $defaultPort, int $defaultDatabase): array
    {
        if ($this->resolveUnixSocketPath($server) !== null) {
            return [$server, $defaultPort, $defaultDatabase];
        }

        if (strpos($server, ':') !== false) {
            [$host, $port] = explode(':', $server, 2);
            return [$host, (int)$port, $defaultDatabase];
        }
        return [$server, $defaultPort, $defaultDatabase];
    }

    /**
     * Build the replica \Redis connections for SlaveAwareRedis. Unreachable replicas are skipped
     *
     * (legacy skips a bad slave and keeps the rest / falls back to master).
     *
     * @param array $slaveSpecs
     * @param string|null $password
     * @param bool $persistent
     * @param string|null $persistentId
     * @param float|null $timeout
     * @param float|null $readTimeout
     * @param int|null $retryInterval
     * @param int|null $connectRetries
     * @return \Redis[]
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    private function createSlaveConnections(
        array $slaveSpecs,
        ?string $password,
        bool $persistent,
        ?string $persistentId,
        ?float $timeout,
        ?float $readTimeout,
        ?int $retryInterval,
        ?int $connectRetries
    ): array {
        $slaves = [];
        foreach ($slaveSpecs as $i => [$sHost, $sPort, $sDatabase]) {
            try {
                $slaves[] = $this->createPhpRedisConnection(
                    $sHost,
                    $sPort,
                    $password,
                    $sDatabase,
                    $persistent,
                    // distinct persistent id per replica so it doesn't collide with the master socket
                    ($persistentId ?? 'default') . '_slave' . $i,
                    $timeout,
                    $readTimeout,
                    $retryInterval,
                    $connectRetries
                );
            } catch (\Throwable $e) { // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock.DetectedCatch
                // skip an unreachable replica; reads fall back to the master
            }
        }
        return $slaves;
    }

    /**
     * Create ultra-optimized Predis connection (Symfony-compatible, maximum performance)
     *
     * @param string $host
     * @param int $port
     * @param string|null $password
     * @param int $database
     * @param bool $persistent
     * @param string|null $persistentId
     * @param float|null $timeout
     * @param float|null $readTimeout
     * @param array $slaveSpecs Read-replica targets [[host,port,db], ...] parsed from load_from_slave
     * @param bool $masterWriteOnly phpredis-only refinement (Predis always routes reads to a replica)
     * @param bool $retryReadsOnMaster phpredis-only refinement (see above)
     * @return OptimizedPredisClient
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    private function createOptimizedPredisConnection(
        string $host,
        int $port,
        ?string $password,
        int $database,
        bool $persistent,
        ?string $persistentId,
        ?float $timeout,
        ?float $readTimeout,
        array $slaveSpecs = [],
        bool $masterWriteOnly = false,
        bool $retryReadsOnMaster = false
    ) {
        $socketPath = $this->resolveUnixSocketPath($host);
        $params = $this->buildPredisConnectionParameters($host, $port, $database, $password);

        // Predis uses `persistent` for socket persistence and `conn_uid` to distinguish
        // persistent sockets to the same Redis endpoint. These are separate from CLIENT SETNAME.
        if ($persistent && $socketPath === null) {
            $params['persistent'] = true;
            // A persistent socket must never be shared by parent/child processes after fork.
            // Include the database so connections to different databases never share one persistent socket.
            $params['conn_uid'] = ($persistentId ?: 'default') . ':' . $database . ':' . getmypid();
        }
        if ($timeout !== null) {
            $params['timeout'] = $timeout;
        }
        if ($readTimeout !== null) {
            $params['read_write_timeout'] = $readTimeout;
        }

        // Single node: no replica configured.
        if (empty($slaveSpecs)) {
            return new OptimizedPredisClient($params, ['exceptions' => false]);
        }

        // Uses Predis replication to route reads to replicas while keeping writes and EVAL
        // on the master, with master fallback on replica errors.
        // Predis always routes reads to replicas, so master read-sharing and retry refinements are phpredis-only.
        $params['role'] = 'master';
        $connections = [$params];
        foreach ($slaveSpecs as [$sHost, $sPort, $sDatabase]) {
            $slaveSocketPath = $this->resolveUnixSocketPath($sHost);
            $slave = $this->buildPredisConnectionParameters($sHost, $sPort, $sDatabase, $password);
            $slave['role'] = 'slave';
            if ($persistent && $slaveSocketPath === null) {
                $slave['persistent'] = true;
                $slave['conn_uid'] = ($persistentId ?: 'default') . ':' . getmypid()
                    . '_slave_' . $sHost . '_' . $sPort . '_' . $sDatabase;
            }
            if ($timeout !== null) {
                $slave['timeout'] = $timeout;
            }
            if ($readTimeout !== null) {
                $slave['read_write_timeout'] = $readTimeout;
            }
            $connections[] = $slave;
        }

        return new OptimizedPredisClient($connections, ['replication' => 'predis', 'exceptions' => false]);
    }

    /**
     * Set Redis client name for better monitoring and debugging
     *
     * @param mixed $connection Redis connection (phpredis, RedisCluster, Relay, or Predis)
     * @param string $clientName Name to set for the client
     * @return void
     */
    private function setRedisClientName($connection, string $clientName): void
    {
        try {
            // Set Redis client name for better monitoring
            if ($connection instanceof \Redis) {
                // phpredis
                $connection->client('SETNAME', $clientName);
                // phpcs:disable Magento2.CodeAnalysis.EmptyBlock
            } elseif ($connection instanceof \RedisCluster) {
                // phpcs:enable Magento2.CodeAnalysis.EmptyBlock
            } elseif ($connection instanceof PredisClient) {
                // Predis
                $connection->client('SETNAME', $clientName);
            } elseif (method_exists($connection, 'client')) {
                // Relay or other compatible implementations
                $connection->client('SETNAME', $clientName);
            }
            // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock
        } catch (\Exception $e) {
            // Intentional no-op: Client name is for monitoring only, failures are non-critical
        }
    }

    /**
     * Create marshaller for serialization
     *
     * Supports igbinary for 70% faster serialization and 58% smaller data size
     *
     * @param string|null $serializer Serializer name ('igbinary' or null for default)
     * @return DefaultMarshaller|null
     */
    private function createMarshaller(?string $serializer): ?DefaultMarshaller
    {
        // If no serializer specified or not 'igbinary', return null (uses default PHP serializer)
        if ($serializer !== 'igbinary') {
            return null;
        }

        // Check if igbinary extension is loaded
        if (!extension_loaded('igbinary')) {
            // Fallback to default PHP serializer if igbinary not available
            return null;
        }

        // Create marshaller with igbinary enabled, true = use igbinary_serialize/igbinary_unserialize
        // false = don't throw on serialization failure (graceful degradation)
        return new DefaultMarshaller(true, false);
    }

    /**
     * Create Memcached cache adapter
     *
     * @param array $options
     * @param string $namespace
     * @param int|null $defaultLifetime
     * @return AdapterInterface
     */
    private function createMemcachedAdapter(
        array $options,
        string $namespace,
        ?int $defaultLifetime
    ): AdapterInterface {
        // Fork-safety: drop connections inherited from a parent process (see resetPooledConnectionsOnFork).
        $this->resetPooledConnectionsOnFork();

        // Build server list (optimized)
        if (isset($options['servers'])) {
            // Multiple servers - optimize with direct assignment
            $servers = [];
            foreach ($options['servers'] as $server) {
                $servers[] = [$server[0] ?? '127.0.0.1', $server[1] ?? 11211];
            }
            $connectionKey = 'memcached:' . hash('sha256', (string)json_encode($servers));
        } else {
            // Single server - fast path
            $host = $options['server'] ?? $options['host'] ?? '127.0.0.1';
            $port = $options['port'] ?? 11211;
            $servers = [[$host, $port]];
            $connectionKey = sprintf('memcached:%s:%d', $host, $port);
        }

        // Check connection pool
        if (!isset($this->connectionPool[$connectionKey])) {
            $this->connectionPool[$connectionKey] = MemcachedAdapter::createConnection($servers);
        }

        return new MemcachedAdapter(
            $this->connectionPool[$connectionKey],
            $namespace,
            $defaultLifetime ?? 0
        );
    }

    /**
     * Create Filesystem cache adapter
     *
     * @param array $options
     * @param string $namespace
     * @param int|null $defaultLifetime
     * @return AdapterInterface
     */
    private function createFilesystemAdapter(
        array $options,
        string $namespace,
        ?int $defaultLifetime
    ): AdapterInterface {
        $cacheDir = !empty($options['cache_dir']) ? $options['cache_dir'] : $this->getCacheDirectory();

        // Add igbinary marshaller support for file cache (70% faster, 58% smaller)
        $serializer = $options['serializer'] ?? null;
        $marshaller = $this->createMarshaller($serializer);

        return new FilesystemAdapter(
            $namespace,
            $defaultLifetime ?? 0,
            $cacheDir,
            $marshaller
        );
    }

    /**
     * Create Magento Database cache adapter
     *
     * @param array $options Backend options (unused - database config is in ResourceConnection)
     * @param string $namespace
     * @param int|null $defaultLifetime
     * @return CacheItemPoolInterface
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    private function createDatabaseAdapter(
        array $options,
        string $namespace,
        ?int $defaultLifetime
    ): CacheItemPoolInterface {
        // Use Magento's existing Database backend (reuses cache/cache_tag tables)
        return new MagentoDatabaseAdapter(
            $this->resource,
            $this->serializer,
            $namespace,
            $defaultLifetime ?? 0
        );
    }

    /**
     * Create APCu cache adapter
     *
     * @param string $namespace
     * @param int|null $defaultLifetime
     * @return AdapterInterface
     */
    private function createApcuAdapter(string $namespace, ?int $defaultLifetime): AdapterInterface
    {
        return new ApcuAdapter(
            $namespace,
            $defaultLifetime ?? 0
        );
    }

    /**
     * Create two-level cache adapter (fast + persistent)
     *
     * Performance optimizations:
     * - Cached extension checks
     * - Optimized adapter selection
     * - String operation optimization
     *
     * @param array $options
     * @param string $namespace
     * @param int|null $defaultLifetime
     * @return AdapterInterface
     */
    private function createTwoLevelAdapter(
        array $options,
        string $namespace,
        ?int $defaultLifetime
    ): AdapterInterface {
        $adapters = [];

        // Fast cache (APCu or Filesystem) - cached extension check
        static $apcuAvailable = null;
        if ($apcuAvailable === null) {
            $apcuAvailable = extension_loaded('apcu') && ini_get('apc.enabled');
        }

        if ($apcuAvailable) {
            $adapters[] = $this->createApcuAdapter($namespace . '_fast', $defaultLifetime);
        } else {
            $fastOptions = $options['fast_backend_options'] ?? [];
            $adapters[] = $this->createFilesystemAdapter($fastOptions, $namespace . '_fast', $defaultLifetime);
        }

        // Persistent cache (Redis or Filesystem) - optimized type check
        $slowOptions = $options['slow_backend_options'] ?? [];
        $slowType = strtolower($options['slow_backend'] ?? 'file');

        if ($slowType === 'redis') {
            $adapters[] = $this->createRedisAdapter($slowOptions, $namespace . '_slow', $defaultLifetime);
        } else {
            $adapters[] = $this->createFilesystemAdapter($slowOptions, $namespace . '_slow', $defaultLifetime);
        }

        return new ChainAdapter($adapters, $defaultLifetime ?? 0);
    }
}
