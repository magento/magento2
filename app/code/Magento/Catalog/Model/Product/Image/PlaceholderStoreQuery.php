<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Image;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

class PlaceholderStoreQuery implements ResetAfterRequestInterface
{
    private const XML_PATH_IMAGE_PLACEHOLDER = 'catalog/placeholder/image_placeholder';

    /**
     * @var string[]
     */
    private array $queryByStoreId = [];

    /**
     * Initialize placeholder configuration dependencies.
     *
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Get the store query needed to resolve its image placeholder.
     *
     * @param StoreInterface $store
     * @return string
     */
    public function get(StoreInterface $store): string
    {
        $storeId = $store->getId();
        if (isset($this->queryByStoreId[$storeId])) {
            return $this->queryByStoreId[$storeId];
        }

        $query = '';
        if ($this->scopeConfig->isSetFlag(Store::XML_PATH_STORE_IN_URL)
            && $this->hasDifferentPlaceholder($store)
        ) {
            $query = '?' . StoreManagerInterface::PARAM_NAME . '=' . $store->getCode();
        }

        $this->queryByStoreId[$storeId] = $query;

        return $query;
    }

    /**
     * Compare placeholders for all possible fallback stores.
     *
     * @param StoreInterface $store
     * @return bool
     */
    private function hasDifferentPlaceholder(StoreInterface $store): bool
    {
        $defaultStore = $this->storeManager->getDefaultStoreView();
        if ($defaultStore === null) {
            return true;
        }

        $websiteId = $store->getWebsiteId();
        if ($websiteId === null || $websiteId === '') {
            return true;
        }

        try {
            $website = $this->storeManager->getWebsite($websiteId);
            $defaultGroupId = $website->getDefaultGroupId();
            if (!$defaultGroupId) {
                return true;
            }
            $group = $this->storeManager->getGroup($defaultGroupId);
            $websiteDefaultStoreId = $group->getDefaultStoreId();
        } catch (NoSuchEntityException) {
            return true;
        }
        if (!$websiteDefaultStoreId) {
            return true;
        }

        $placeholders = [];
        foreach ([$store->getId(), $defaultStore->getId(), $websiteDefaultStoreId] as $storeId) {
            if (!isset($placeholders[$storeId])) {
                $placeholders[$storeId] = (string)$this->scopeConfig->getValue(
                    self::XML_PATH_IMAGE_PLACEHOLDER,
                    ScopeInterface::SCOPE_STORE,
                    $storeId
                );
            }
        }

        return count(array_unique($placeholders)) > 1;
    }

    /**
     * @inheritDoc
     */
    public function _resetState(): void
    {
        $this->queryByStoreId = [];
    }
}
