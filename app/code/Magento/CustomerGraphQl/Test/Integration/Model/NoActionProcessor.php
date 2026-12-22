<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Integration\Model;

use Magento\GraphQl\Model\Query\ContextParametersInterface;
use Magento\GraphQl\Model\Query\ContextParametersProcessorInterface;

/**
 * Test-only context parameters processor that leaves the context parameters untouched
 */
class NoActionProcessor implements ContextParametersProcessorInterface
{
    /**
     * @inheritDoc
     */
    public function execute(ContextParametersInterface $contextParameters): ContextParametersInterface
    {
        return $contextParameters;
    }
}
