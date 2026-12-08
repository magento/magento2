<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Session\SaveHandler\Valkey;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State;
use Magento\Framework\Session\SaveHandler\Redis\Config as RedisConfig;

/**
 * Valkey session save handler configuration.
 *
 * Reads values from the session/valkey deployment config group and falls back
 * to the session/redis group for any key that is not set.
 */
class Config extends RedisConfig
{
    /**
     * Deployment config path prefix of the Valkey session settings
     */
    private const CONFIG_PATH_PREFIX = 'session/valkey/';

    /**
     * @var DeploymentConfig
     */
    private DeploymentConfig $deploymentConfig;

    /**
     * @var State
     */
    private State $appState;

    /**
     * @param DeploymentConfig $deploymentConfig
     * @param State $appState
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        DeploymentConfig $deploymentConfig,
        State $appState,
        ScopeConfigInterface $scopeConfig
    ) {
        parent::__construct($deploymentConfig, $appState, $scopeConfig);
        $this->deploymentConfig = $deploymentConfig;
        $this->appState = $appState;
    }

    /**
     * @inheritdoc
     */
    public function getLogLevel()
    {
        return $this->getValkeyValue('log_level') ?? parent::getLogLevel();
    }

    /**
     * @inheritdoc
     */
    public function getHost()
    {
        return $this->getValkeyValue('host') ?? parent::getHost();
    }

    /**
     * @inheritdoc
     */
    public function getPort()
    {
        return $this->getValkeyValue('port') ?? parent::getPort();
    }

    /**
     * @inheritdoc
     */
    public function getDatabase()
    {
        return $this->getValkeyValue('database') ?? parent::getDatabase();
    }

    /**
     * @inheritdoc
     */
    public function getPassword()
    {
        return $this->getValkeyValue('password') ?? parent::getPassword();
    }

    /**
     * @inheritdoc
     */
    public function getTimeout()
    {
        return $this->getValkeyValue('timeout') ?? parent::getTimeout();
    }

    /**
     * @inheritdoc
     */
    public function getRetries()
    {
        return $this->getValkeyValue('retries') ?? parent::getRetries();
    }

    /**
     * @inheritdoc
     */
    public function getPersistentIdentifier()
    {
        return $this->getValkeyValue('persistent_identifier') ?? parent::getPersistentIdentifier();
    }

    /**
     * @inheritdoc
     */
    public function getCompressionThreshold()
    {
        return $this->getValkeyValue('compression_threshold') ?? parent::getCompressionThreshold();
    }

    /**
     * @inheritdoc
     */
    public function getCompressionLibrary()
    {
        return $this->getValkeyValue('compression_library') ?? parent::getCompressionLibrary();
    }

    /**
     * @inheritdoc
     */
    public function getMaxConcurrency()
    {
        return $this->getValkeyValue('max_concurrency') ?? parent::getMaxConcurrency();
    }

    /**
     * @inheritdoc
     */
    public function getMinLifetime()
    {
        return $this->getValkeyValue('min_lifetime') ?? parent::getMinLifetime();
    }

    /**
     * @inheritdoc
     */
    public function getDisableLocking()
    {
        return $this->getValkeyValue('disable_locking') ?? parent::getDisableLocking();
    }

    /**
     * @inheritdoc
     */
    public function getBotLifetime()
    {
        return $this->getValkeyValue('bot_lifetime') ?? parent::getBotLifetime();
    }

    /**
     * @inheritdoc
     */
    public function getBotFirstLifetime()
    {
        return $this->getValkeyValue('bot_first_lifetime') ?? parent::getBotFirstLifetime();
    }

    /**
     * @inheritdoc
     */
    public function getFirstLifetime()
    {
        return $this->getValkeyValue('first_lifetime') ?? parent::getFirstLifetime();
    }

    /**
     * @inheritdoc
     */
    public function getBreakAfter()
    {
        return $this->getValkeyValue('break_after_' . $this->appState->getAreaCode()) ?? parent::getBreakAfter();
    }

    /**
     * @inheritdoc
     */
    public function getSentinelServers()
    {
        return $this->getValkeyValue('sentinel_servers') ?? parent::getSentinelServers();
    }

    /**
     * @inheritdoc
     */
    public function getSentinelMaster()
    {
        return $this->getValkeyValue('sentinel_master') ?? parent::getSentinelMaster();
    }

    /**
     * @inheritdoc
     */
    public function getSentinelVerifyMaster()
    {
        return $this->getValkeyValue('sentinel_verify_master') ?? parent::getSentinelVerifyMaster();
    }

    /**
     * @inheritdoc
     */
    public function getSentinelConnectRetries()
    {
        return $this->getValkeyValue('sentinel_connect_retries') ?? parent::getSentinelConnectRetries();
    }

    /**
     * Get a value from the session/valkey deployment config group
     *
     * @param string $key
     * @return mixed
     */
    private function getValkeyValue(string $key)
    {
        return $this->deploymentConfig->get(self::CONFIG_PATH_PREFIX . $key);
    }
}
