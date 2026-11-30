<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Reflection\Test\Unit\Fixture\NativeTypes;

interface DocumentedContractInterface
{
    /**
     * @return string Contract.
     */
    public function getFromInterface(): int;

    /**
     * @return string[] Items.
     */
    public function getItemsFromInterface(): array;
}
