<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ConfigurableProduct\Model\Plugin;

use Magento\Catalog\Model\Product\Type as ProductTypes;
use Magento\Catalog\Model\ResourceModel\Product\Website\Link as ProductWebsiteLink;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable as ConfigurableType;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Store\Model\Store;

/**
 *  Extender of product identities for child of configurable products
 */
class ProductIdentitiesExtender implements ResetAfterRequestInterface
{
    /**
     * @var ConfigurableType
     */
    private $configurableType;

    /**
     * @var ProductWebsiteLink
     */
    private $productWebsiteLink;

    /**
     * @var array
     */
    private $cacheParentIdsByChild = [];

    /**
     * @var array
     */
    private $cacheWebsiteIdsByParent = [];

    /**
     * @param ConfigurableType $configurableType
     * @param ProductRepositoryInterface $productRepository Not used any more: parents are not loaded.
     * @param ProductWebsiteLink $productWebsiteLink
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function __construct(
        ConfigurableType $configurableType,
        ProductRepositoryInterface $productRepository,
        ProductWebsiteLink $productWebsiteLink
    ) {
        $this->configurableType = $configurableType;
        $this->productWebsiteLink = $productWebsiteLink;
    }

    /**
     * Add the cache tags of the configurable parents to the identities of a child product
     *
     * Only the parent's own product cache tag is added. The parent is not loaded: a full product
     * load per parent ran for every child product shown in a listing (category, search, widgets)
     * just to read back that tag, because an unchanged, freshly loaded product has no other
     * product-specific identities.
     *
     * @param Product $subject
     * @param array $identities
     * @return array
     */
    public function afterGetIdentities(Product $subject, array $identities): array
    {
        if ($subject->getTypeId() !== ProductTypes::TYPE_SIMPLE) {
            return $identities;
        }

        $store = $subject->getStore();
        $checkWebsite = Store::DEFAULT_STORE_ID !== (int) $store->getId();
        foreach ($this->getParentIdsByChild($subject->getId()) as $parentId) {
            if ($checkWebsite && !in_array($store->getWebsiteId(), $this->getParentWebsiteIds($parentId))) {
                continue;
            }
            $identities[] = Product::CACHE_TAG . '_' . $parentId;
        }

        return array_unique($identities);
    }

    /**
     * Get parent ids by child with cache use
     *
     * @param int $childId
     * @return array
     */
    private function getParentIdsByChild($childId)
    {
        if (!isset($this->cacheParentIdsByChild[$childId])) {
            $this->cacheParentIdsByChild[$childId] = $this->configurableType->getParentIdsByChild($childId);
        }

        return $this->cacheParentIdsByChild[$childId];
    }

    /**
     * Get the website ids of a parent product with cache use
     *
     * @param int|string $parentId
     * @return array
     */
    private function getParentWebsiteIds($parentId): array
    {
        if (!isset($this->cacheWebsiteIdsByParent[$parentId])) {
            $this->cacheWebsiteIdsByParent[$parentId] = $this->productWebsiteLink->getWebsiteIdsByProductId($parentId);
        }

        return $this->cacheWebsiteIdsByParent[$parentId];
    }

    /**
     * @inheritDoc
     */
    public function _resetState(): void
    {
        $this->cacheParentIdsByChild = [];
        $this->cacheWebsiteIdsByParent = [];
    }
}
