<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Model;

/**
 * Targeted eviction of an entity and its hydrated object graph from a repository.
 */
interface EntityCacheInterface
{
    /**
     * Discard cached state without changing persistence.
     *
     * @param int $id
     * @return void
     */
    public function removeFromRegistry(int $id): void;
}
