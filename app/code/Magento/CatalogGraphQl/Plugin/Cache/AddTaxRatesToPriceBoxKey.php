<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogGraphQl\Plugin\Cache;

use Magento\CatalogGraphQl\Model\Tax\CustomerTaxRates;
use Magento\Framework\Pricing\Render\PriceBox;

/**
 * Keeps the HTML of a price separately for customers with different tax rates
 */
class AddTaxRatesToPriceBoxKey
{
    /**
     * @param CustomerTaxRates $customerTaxRates
     */
    public function __construct(private readonly CustomerTaxRates $customerTaxRates)
    {
    }

    /**
     * Add the tax rates of the product
     *
     * @param PriceBox $subject
     * @param string $result
     * @return string
     */
    public function afterGetCacheKey(PriceBox $subject, $result)
    {
        if (!$this->customerTaxRates->isApplicable()) {
            return $result;
        }
        $productTaxClassId = (int)$subject->getSaleableItem()->getTaxClassId();

        return $result . '-' . implode('_', $this->customerTaxRates->getRateIds($productTaxClassId));
    }
}
