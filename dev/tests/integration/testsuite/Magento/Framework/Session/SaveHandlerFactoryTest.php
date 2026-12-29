<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Session;

use Magento\Framework\Config\ConfigOptionsListConstants;
use Magento\Framework\Session\SaveHandler\Redis;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class SaveHandlerFactoryTest extends TestCase
{
    /**
     * The "valkey" save method must not fall back to the native files handler.
     */
    public function testCreateValkeyHandler(): void
    {
        $factory = Bootstrap::getObjectManager()->get(SaveHandlerFactory::class);

        $this->assertInstanceOf(
            Redis::class,
            $factory->create(ConfigOptionsListConstants::SESSION_SAVE_VALKEY)
        );
    }
}
