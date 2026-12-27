<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Setup;

/**
 * Lets a module provide the database connection that setup uses before any module configuration is loaded.
 *
 * Call register() from the module's registration.php.
 */
class ConnectionAdapterRegistrar
{
    /**
     * @var array<string, array{adapter: callable, quote: callable}>
     */
    private static array $engines = [];

    /**
     * Register the connection for a "db-engine" value
     *
     * @param string $engine
     * @param callable $adapter Gets the object manager and the connection settings, returns
     *     \Magento\Framework\App\ResourceConnection\ConnectionAdapterInterface
     * @param callable $quote Returns \Magento\Framework\DB\Platform\Quote
     * @return void
     */
    public static function register(string $engine, callable $adapter, callable $quote): void
    {
        self::$engines[strtolower($engine)] = ['adapter' => $adapter, 'quote' => $quote];
    }

    /**
     * Get the factories registered for an engine, or null to use the built-in MySQL connection
     *
     * @param string $engine
     * @return array{adapter: callable, quote: callable}|null
     */
    public static function get(string $engine): ?array
    {
        return self::$engines[strtolower($engine)] ?? null;
    }
}
