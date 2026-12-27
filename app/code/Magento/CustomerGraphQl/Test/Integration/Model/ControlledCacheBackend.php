<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Integration\Model;

use Magento\Framework\Cache\CacheConstants;

/**
 * Test-only in-memory cache storage with tag cleaning and a controllable clock
 *
 * It honors the lifetime requested on save against its own clock, so expiry of an entry can be exercised without
 * waiting for real time to pass. Entries saved without a lifetime never expire.
 */
class ControlledCacheBackend
{
    /**
     * @var array
     */
    private array $entries = [];

    /**
     * @var int
     */
    private int $clockOffset = 0;

    /**
     * Move the backend clock forward
     *
     * @param int $seconds
     * @return void
     */
    public function advanceClock(int $seconds): void
    {
        $this->clockOffset += $seconds;
    }

    /**
     * Load data of a live entry
     *
     * @param string $identifier
     * @return string|false
     */
    public function load(string $identifier)
    {
        $this->dropExpired();
        return isset($this->entries[$identifier]) ? $this->entries[$identifier]['data'] : false;
    }

    /**
     * Save an entry with tags and an optional lifetime in seconds
     *
     * @param string $data
     * @param string $identifier
     * @param string[] $tags
     * @param int|false|null $lifetime
     * @return bool
     */
    public function save(string $data, string $identifier, array $tags, $lifetime): bool
    {
        $this->entries[$identifier] = [
            'data' => $data,
            'tags' => array_map('strtoupper', $tags),
            'expiresAt' => is_numeric($lifetime) ? $this->now() + (int)$lifetime : null,
        ];
        return true;
    }

    /**
     * Clean entries the way the cache frontend does
     *
     * @param string $mode
     * @param string[] $tags
     * @return bool
     */
    public function clean(string $mode, array $tags): bool
    {
        if ($mode === CacheConstants::CLEANING_MODE_ALL) {
            $this->entries = [];
            return true;
        }
        $tags = array_map('strtoupper', $tags);
        foreach ($this->entries as $identifier => $entry) {
            if (array_intersect($tags, $entry['tags'])) {
                unset($this->entries[$identifier]);
            }
        }
        return true;
    }

    /**
     * Lose every stored entry the way a capacity eviction would, bypassing the cache clean operation
     *
     * @return void
     */
    public function evictEverything(): void
    {
        $this->entries = [];
    }

    /**
     * Whether a live entry exists
     *
     * @param string $identifier
     * @return bool
     */
    public function has(string $identifier): bool
    {
        return $this->load($identifier) !== false;
    }

    /**
     * Remove a stored entry
     *
     * @param string $identifier
     * @return bool
     */
    public function remove(string $identifier): bool
    {
        unset($this->entries[$identifier]);
        return true;
    }

    /**
     * Remove entries whose lifetime elapsed on the backend clock
     *
     * @return void
     */
    private function dropExpired(): void
    {
        foreach ($this->entries as $identifier => $entry) {
            if ($entry['expiresAt'] !== null && $entry['expiresAt'] <= $this->now()) {
                unset($this->entries[$identifier]);
            }
        }
    }

    /**
     * Current backend time in seconds
     *
     * @return int
     */
    private function now(): int
    {
        return time() + $this->clockOffset;
    }
}
