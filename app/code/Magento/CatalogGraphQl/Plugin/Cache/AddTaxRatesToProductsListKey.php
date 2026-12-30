<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogGraphQl\Plugin\Cache;

use Magento\CatalogGraphQl\Model\Tax\CustomerTaxRates;
use Magento\CatalogWidget\Block\Product\ProductsList;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Keeps the products list widget separately for customers with different tax rates
 *
 * On the storefront the block reads the rates from the HTTP context. They are not set there in a GraphQL request.
 */
class AddTaxRatesToProductsListKey
{
    /**
     * @param CustomerTaxRates $customerTaxRates
     * @param Json $json
     */
    public function __construct(
        private readonly CustomerTaxRates $customerTaxRates,
        private readonly Json $json
    ) {
    }

    /**
     * Add the tax rates of each product tax class
     *
     * @param ProductsList $subject
     * @param array $result
     * @return array
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetCacheKeyInfo(ProductsList $subject, array $result): array
    {
        if (!$this->customerTaxRates->isApplicable()) {
            return $result;
        }
        $result[] = $this->json->serialize($this->customerTaxRates->getRateIdsByProductTaxClass());

        return $result;
    }
}
