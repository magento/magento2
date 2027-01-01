<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Model\Collector;

use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Collector\Config\PolicyReaderPool;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Reads Magento config.
 */
class ConfigCollector implements PolicyCollectorInterface, ResetAfterRequestInterface
{
    /**
     * @var ScopeConfigInterface
     */
    private $config;

    /**
     * @var PolicyReaderPool
     */
    private $readersPool;

    /**
     * @var State
     */
    private $state;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var Http
     */
    private Http $request;

    /**
     * @var array|null
     */
    private ?array $lastConfig = null;

    /**
     * @var PolicyInterface[]
     */
    private array $lastPolicies = [];

    /**
     * @param ScopeConfigInterface $config
     * @param PolicyReaderPool $readersPool
     * @param State $state
     * @param StoreManagerInterface $storeManager
     * @param Http|null $request
     */
    public function __construct(
        ScopeConfigInterface $config,
        PolicyReaderPool $readersPool,
        State $state,
        StoreManagerInterface $storeManager,
        ?Http $request = null
    ) {
        $this->config = $config;
        $this->readersPool = $readersPool;
        $this->state = $state;
        $this->storeManager = $storeManager;

        $this->request = $request
            ?? ObjectManager::getInstance()->get(Http::class);
    }

    /**
     * @inheritDoc
     */
    public function collect(array $defaultPolicies = []): array
    {
        $collected = $defaultPolicies;

        $configArea = null;
        $area = $this->state->getAreaCode();
        if ($area === Area::AREA_ADMINHTML) {
            $configArea = 'admin';
        } elseif ($area === Area::AREA_FRONTEND) {
            $configArea = 'storefront';
        }

        if ($configArea) {
            $policiesConfigGlobal = $this->config->getValue(
                'csp/policies/' . $configArea,
                ScopeInterface::SCOPE_STORE,
                $this->storeManager->getStore()
            );

            $policiesConfigLocal = $this->config->getValue(
                sprintf(
                    'csp/policies/%s_%s',
                    $configArea,
                    $this->request->getFullActionName()
                ),
                ScopeInterface::SCOPE_STORE,
                $this->storeManager->getStore()
            );

            $policiesConfig = is_array($policiesConfigLocal) ?
                array_replace_recursive($policiesConfigGlobal, $policiesConfigLocal) :
                $policiesConfigGlobal;

            if (is_array($policiesConfig) && $policiesConfig) {
                array_push($collected, ...$this->readPolicies($policiesConfig));
            }
        }

        return $collected;
    }

    /**
     * @inheritDoc
     */
    public function _resetState(): void
    {
        $this->lastConfig = null;
        $this->lastPolicies = [];
    }

    /**
     * Read policies or reuse the last ones.
     *
     * @param array $policiesConfig
     * @return PolicyInterface[]
     */
    private function readPolicies(array $policiesConfig): array
    {
        // Called for every inline script
        if ($policiesConfig !== $this->lastConfig) {
            $policies = [];
            foreach ($policiesConfig as $policyConfig) {
                $policies[] = $this->readersPool->getReader($policyConfig['policy_id'])
                    ->read($policyConfig['policy_id'], $policyConfig);
            }
            $this->lastPolicies = $policies;
            $this->lastConfig = $policiesConfig;
        }

        return $this->lastPolicies;
    }
}
