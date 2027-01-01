<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Model\SubresourceIntegrity;

/**
 * Storage that provides hashes without serialization.
 */
interface HashListStorageInterface extends StorageInterface
{
    /**
     * Load hashes by asset path.
     *
     * @param string|null $context
     * @return string[]
     */
    public function loadHashes(?string $context): array;
}
