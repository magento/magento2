<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Session\Test\Unit\SaveHandler\Valkey;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State;
use Magento\Framework\Session\SaveHandler\Valkey\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    /**
     * Valkey connection values are read from the session/valkey deployment config group.
     */
    public function testReadsValkeyGroup(): void
    {
        $config = $this->createConfig(
            [
                'session/valkey/host' => 'valkey-host',
                'session/valkey/port' => '6380',
                'session/valkey/database' => '3',
                'session/valkey/break_after_frontend' => '7',
                'session/redis/host' => 'redis-host',
                'session/redis/port' => '6379',
                'session/redis/database' => '2',
                'session/redis/break_after_frontend' => '5',
            ],
            'frontend'
        );

        $this->assertSame('valkey-host', $config->getHost());
        $this->assertSame('6380', $config->getPort());
        $this->assertSame('3', $config->getDatabase());
        $this->assertSame('7', $config->getBreakAfter());
    }

    /**
     * A key missing from session/valkey falls back to the session/redis group.
     */
    public function testFallsBackToRedisGroup(): void
    {
        $config = $this->createConfig(
            [
                'session/valkey/host' => 'valkey-host',
                'session/redis/port' => '6379',
                'session/redis/break_after_adminhtml' => '30',
            ],
            'adminhtml'
        );

        $this->assertSame('valkey-host', $config->getHost());
        $this->assertSame('6379', $config->getPort());
        $this->assertSame('30', $config->getBreakAfter());
    }

    /**
     * Create the config with a deployment config holding the given flat values.
     *
     * @param array $values
     * @param string $areaCode
     * @return Config
     */
    private function createConfig(array $values, string $areaCode): Config
    {
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturnCallback(
            static fn ($key) => $values[$key] ?? null
        );
        $appState = $this->createStub(State::class);
        $appState->method('getAreaCode')->willReturn($areaCode);

        return new Config($deploymentConfig, $appState, $this->createStub(ScopeConfigInterface::class));
    }
}
