<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Setup\Test\Unit;

use Magento\Framework\Setup\ConnectionAdapterRegistrar;
use PHPUnit\Framework\TestCase;

class ConnectionAdapterRegistrarTest extends TestCase
{
    public function testRegisteredEngineIsFoundCaseInsensitively(): void
    {
        $adapter = static fn () => 'adapter';
        $quote = static fn () => 'quote';
        ConnectionAdapterRegistrar::register('Unit-Test-Engine', $adapter, $quote);

        $this->assertSame(
            ['adapter' => $adapter, 'quote' => $quote],
            ConnectionAdapterRegistrar::get('unit-test-engine')
        );
    }

    public function testBuiltInEnginesUseTheDefaultConnection(): void
    {
        $this->assertNull(ConnectionAdapterRegistrar::get(''));
        $this->assertNull(ConnectionAdapterRegistrar::get('innodb'));
    }
}
