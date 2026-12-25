<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Framework\App;

use Magento\Framework\Config\ConfigOptionsListConstants;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\RuntimeException;
use Magento\Framework\Phrase;

/**
 * Application deployment configuration
 *
 * @api
 * @since 100.0.2
 */
class DeploymentConfig
{
    private const MAGENTO_ENV_PREFIX = 'MAGENTO_DC_';
    private const ENV_NAME_PATTERN = '~^#env\(\s*(?<name>\w+)\s*(,\s*"(?<default>[^"]+)")?\)$~';
    private const OVERRIDE_KEY = self::MAGENTO_ENV_PREFIX . '_OVERRIDE';

    /**
     * Configuration reader
     *
     * @var DeploymentConfig\Reader
     */
    private $reader;

    /**
     * Configuration data
     *
     * @var array|null
     */
    private ?array $data = null;

    /**
     * Flattened data
     *
     * @var array|null
     */
    private ?array $flatData = null;

    /**
     * Injected configuration data
     *
     * @var array
     */
    private $overrideData;

    /**
     * Data can be optionally injected in the constructor. This object's public interface is intentionally immutable
     *
     * @param DeploymentConfig\Reader $reader
     * @param array $overrideData
     */
    public function __construct(DeploymentConfig\Reader $reader, $overrideData = [])
    {
        $this->reader = $reader;
        $this->overrideData = $overrideData;
    }

    /**
     * Gets data from flattened data
     *
     * @param string $key
     * @param mixed $defaultValue
     * @return mixed|null
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function get($key = null, $defaultValue = null)
    {
        $this->loadFlatData();
        if ($key === null) {
            return $this->flatData;
        }
        $result = $this->getByKey($key) ?? $this->getEnvVar($key);
        return $result ?? $defaultValue;
    }

    /**
     * Checks if data available
     *
     * @return bool
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function isAvailable()
    {
        return $this->get(ConfigOptionsListConstants::CONFIG_PATH_INSTALL_DATE) !== null;
    }

    /**
     * Gets a value specified key from config data
     *
     * @param string|null $key
     * @return null|mixed
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function getConfigData($key = null)
    {
        $this->loadData();
        if ($key === null) {
            return $this->data;
        }
        $result = $this->getConfigDataByKey($key);
        return $result;
    }

    /**
     * Resets config data
     *
     * @return void
     */
    public function resetData()
    {
        $this->data = null;
        $this->flatData = null;
    }

    /**
     * Check if data from deploy files is available
     *
     * @return bool
     * @throws FileSystemException
     * @throws RuntimeException
     * @since 100.1.3
     */
    public function isDbAvailable()
    {
        return $this->getConfigData('db') !== null;
    }

    /**
     * Get additional configuration from env variable MAGENTO_DC__OVERRIDE
     *
     * Data should be JSON encoded
     *
     * @return array
     */
    private function getEnvOverride() : array
    {
        $env = getenv(self::OVERRIDE_KEY);
        return !empty($env) ? (json_decode($env, true) ?? []) : [];
    }

    /**
     * Loads the configuration data
     *
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    private function loadData(): void
    {
        if (null !== $this->data) {
            return;
        }

        $data = $this->reader->load();
        $this->data = array_replace(
            $data,
            $this->overrideData ?? [],
            $this->getEnvOverride()
        );
        $this->flatData = null;
    }

    /**
     * Loads the configuration data
     *
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    private function loadFlatData(): void
    {
        $this->loadData();
        if (null !== $this->flatData) {
            return;
        }

        // flatten data for config retrieval using get()
        // conventional MAGENTO_DC_* env vars are applied to get() only; getConfigData() keeps returning
        // deployment file data merged with constructor and MAGENTO_DC__OVERRIDE data
        $flatData = $this->flattenParams($this->data);
        $envVars = $this->resolveEnvVarPaths($this->getEnvVars());
        foreach ($this->flattenParams($this->getNestedEnvVars($envVars)) as $path => $value) {
            if (!is_array($value)) {
                continue;
            }
            if (!array_key_exists($path, $flatData)) {
                $flatData[$path] = $value;
            } elseif (is_array($flatData[$path])) {
                $flatData[$path] = $this->mergeNestedEnvVars($flatData[$path], $value);
            }
        }
        $this->flatData = $envVars + $flatData;
    }

    /**
     * Normalize environment variable
     *
     * @param string $value
     * @return string|bool
     */
    private function normalizeEnvVar(string $value): string|bool
    {
        return match ($value) {
            'true', 'TRUE' => true,
            'false', 'FALSE' => false,
            default => $value,
        };
    }

    /**
     * Load conventional MAGENTO_DC_* environment variables as flat config paths
     *
     * MAGENTO_DC_DB__CONNECTION__DEFAULT__HOST is returned as db/connection/default/host. Names that do not start
     * with MAGENTO_DC_, MAGENTO_DC__OVERRIDE, and names with an empty path segment (e.g. MAGENTO_DC___DB) or a
     * segment containing "/" are ignored. Values are normalized booleans or raw strings; #env(...) placeholders
     * in them are not substituted.
     *
     * @return array
     */
    private function getEnvVars(): array
    {
        $envVars = [];
        // allow reading values from env variables by convention
        // MAGENTO_DC_{path}, like db/connection/default/host =>
        // can be overwritten by MAGENTO_DC_DB__CONNECTION__DEFAULT__HOST
        foreach (getenv() as $key => $value) {
            if (!str_starts_with($key, self::MAGENTO_ENV_PREFIX) || $key === self::OVERRIDE_KEY) {
                continue;
            }
            $segments = explode('__', substr($key, strlen(self::MAGENTO_ENV_PREFIX)));
            foreach ($segments as $segment) {
                if ($segment === '' || str_contains($segment, '/')) {
                    continue 2;
                }
            }
            $envVars[strtolower(implode('/', $segments))] = $this->normalizeEnvVar($value);
        }

        return $envVars;
    }

    /**
     * Convert flat conventional env var paths into a nested array
     *
     * Paths are applied shallow-first, so a deeper path replaces a conflicting scalar parent in the nested result;
     * the scalar parent itself is still returned for its exact path by the flat env overlay.
     *
     * @param array $envVars
     * @return array
     */
    private function getNestedEnvVars(array $envVars): array
    {
        uksort(
            $envVars,
            static function (string $firstPath, string $secondPath): int {
                $depthComparison = substr_count($firstPath, '/') <=> substr_count($secondPath, '/');
                return $depthComparison ?: strcmp($firstPath, $secondPath);
            }
        );

        $nestedEnvVars = [];
        foreach ($envVars as $path => $value) {
            $this->setNestedValue($nestedEnvVars, explode('/', (string)$path), $value);
        }

        return $nestedEnvVars;
    }

    /**
     * Map lowercased conventional env var paths to the key spelling used in the deployment config
     *
     * Each path segment is matched against the configuration exactly first, then case-insensitively, so
     * MAGENTO_DC_MODULES__MAGENTO_CATALOG addresses modules/Magento_Catalog. Segments without a match keep the
     * lowercase name, except an env-only db/connection/<name>/initstatements, which uses the initStatements key
     * read by the database adapter.
     *
     * @param array $envVars
     * @return array
     */
    private function resolveEnvVarPaths(array $envVars): array
    {
        $resolvedEnvVars = [];
        foreach ($envVars as $path => $value) {
            $resolvedEnvVars[$this->resolveEnvVarPath(explode('/', (string)$path))] = $value;
        }

        return $resolvedEnvVars;
    }

    /**
     * Map one lowercased env var path to the deployment config key spelling
     *
     * A segment that matches a key exactly or case-insensitively takes that key's spelling. Only an unmatched
     * initstatements segment of a db/connection/<name> path is mapped to the initStatements key.
     *
     * @param string[] $segments
     * @return string
     */
    private function resolveEnvVarPath(array $segments): string
    {
        $config = $this->data;
        $matchedSegments = 0;
        foreach ($segments as $index => $segment) {
            $key = is_array($config) ? $this->findConfigKey($config, $segment) : null;
            if ($key === null) {
                break;
            }
            $segments[$index] = (string)$key;
            $config = $config[$key];
            $matchedSegments++;
        }
        $dbConnectionsPath = strtolower(implode('/', array_slice($segments, 0, 2)));
        if (count($segments) === 4
            && $matchedSegments < 4
            && $dbConnectionsPath === ConfigOptionsListConstants::CONFIG_PATH_DB_CONNECTIONS
            && $segments[3] === strtolower(ConfigOptionsListConstants::KEY_INIT_STATEMENTS)
        ) {
            $segments[3] = ConfigOptionsListConstants::KEY_INIT_STATEMENTS;
        }

        return implode('/', $segments);
    }

    /**
     * Find a config key by exact name, or case-insensitively when there is no exact match
     *
     * @param array $config
     * @param string $segment
     * @return int|string|null
     */
    private function findConfigKey(array $config, string $segment): int|string|null
    {
        if (array_key_exists($segment, $config)) {
            return $segment;
        }
        foreach (array_keys($config) as $key) {
            if (strtolower((string)$key) === $segment) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Merge nested conventional env vars into a parent config array returned by get()
     *
     * Missing keys are added, arrays are merged recursively and scalars replace scalars. A value whose type
     * differs (array vs scalar) keeps the deployment config value, so file-backed paths stay readable; the env
     * value is still returned for its own exact path by the flat env overlay in loadFlatData().
     *
     * @param array $config
     * @param array $envVars
     * @return array
     */
    private function mergeNestedEnvVars(array $config, array $envVars): array
    {
        foreach ($envVars as $key => $value) {
            if (!array_key_exists($key, $config)) {
                $config[$key] = $value;
            } elseif (is_array($config[$key]) && is_array($value)) {
                $config[$key] = $this->mergeNestedEnvVars($config[$key], $value);
            } elseif (!is_array($config[$key]) && !is_array($value)) {
                $config[$key] = $value;
            }
        }

        return $config;
    }

    /**
     * Set value in a nested array using path segments
     *
     * Deeper paths replace conflicting scalar parent values.
     *
     * @param array $data
     * @param array $path
     * @param mixed $value
     * @return void
     */
    private function setNestedValue(array &$data, array $path, $value): void
    {
        $current = &$data;
        $lastKey = array_pop($path);

        foreach ($path as $key) {
            if (!isset($current[$key]) || !is_array($current[$key])) {
                $current[$key] = [];
            }
            $current = &$current[$key];
        }

        $current[$lastKey] = $value;
    }

    /**
     * Get environment variable
     *
     * @param string $key
     * @return string|bool|null
     */
    private function getEnvVar(string $key): string|bool|null
    {
        $envVar = self::MAGENTO_ENV_PREFIX . str_replace('/', '__', strtoupper($key));
        $value = getenv($envVar);

        return $value !== false ? $this->normalizeEnvVar($value) : null;
    }

    /**
     * Build the flat path of a config key
     *
     * A null or empty parent path means the key is at the root. A "0" parent path is a valid root key.
     *
     * @param string|null $path
     * @param int|string $key
     * @return int|string
     */
    private function getFlatPath(?string $path, int|string $key): int|string
    {
        return (string)$path !== '' ? $path . '/' . $key : $key;
    }

    /**
     * Array keys conversion
     *
     * Convert associative array of arbitrary depth to a flat associative array with concatenated key path as keys
     * each level of array is accessible by path key
     *
     * @param array $params
     * @param string|null $path
     * @param array|null $flattenResult
     * @return array
     * @throws RuntimeException
     */
    private function flattenParams(array $params, ?string $path = null, ?array &$flattenResult = null): array
    {
        if (null === $flattenResult) {
            $flattenResult = [];
        }

        foreach ($params as $key => $param) {
            $newPath = $this->getFlatPath($path, $key);
            if (isset($flattenResult[$newPath])) {
                //phpcs:ignore Magento2.Exceptions.DirectThrow
                throw new RuntimeException(new Phrase("Key collision '%1' is already defined.", [$newPath]));
            }

            if (is_array($param)) {
                $flattenResult[$newPath] = $param;
                $this->flattenParams($param, $newPath, $flattenResult);
            } else {
                // allow reading values from env variables
                // value need to be specified in %env(NAME, "default value")% format
                // like #env(DB_PASSWORD), #env(DB_NAME, "test")
                if ($param !== null && preg_match(self::ENV_NAME_PATTERN, $param, $matches)) {
                    $param = getenv($matches['name']) ?: ($matches['default'] ?? null);
                }

                $flattenResult[$newPath] = $param;
            }
        }

        return $flattenResult;
    }

    /**
     * Returns flat data by key
     *
     * @param string $key
     * @return mixed|null
     */
    private function getByKey(string $key)
    {
        if (array_key_exists($key, $this->flatData) && $this->flatData[$key] === null) {
            return '';
        }

        return $this->flatData[$key] ?? null;
    }

    /**
     * Returns data by key
     *
     * @param string|null $key
     * @return mixed|null
     */
    private function getConfigDataByKey(?string $key)
    {
        return $this->data[$key] ?? null;
    }

    /**
     * Disable show internals with var_dump
     *
     * @see https://www.php.net/manual/en/language.oop5.magic.php#object.debuginfo
     * @return array
     */
    public function __debugInfo()
    {
        return [];
    }
}
