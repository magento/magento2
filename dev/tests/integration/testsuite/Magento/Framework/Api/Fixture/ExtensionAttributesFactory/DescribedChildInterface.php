<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Api\TestFixture;

interface DescribedChildInterface extends DocumentedReturnInterface
{
    /**
     * Retrieve extension attributes.
     */
    public function getExtensionAttributes(): DescribedChildExtensionInterface;
}
