<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */

namespace Magento\CatalogRule\Observer;

class RulePricesStorage
{
    /**
     * Store calculated catalog rules prices for products
     * Prices collected per website, customer group, date and product
     *
     * @var array
     */
    private $rulePrices = [];

    /**
     * Get rule price key
     *
     * @param \DateTimeInterface $date
     * @param int|string $websiteId
     * @param int|string $customerGroupId
     * @param int|string $productId
     * @return string
     */
    public function getKey(\DateTimeInterface $date, $websiteId, $customerGroupId, $productId): string
    {
        return implode('|', [$date->format('Y-m-d'), $websiteId, $customerGroupId, $productId]);
    }

    /**
     * Get rule price
     *
     * @param string $id
     * @return false|float
     */
    public function getRulePrice($id)
    {
        return $this->rulePrices[$id] ?? false;
    }

    /**
     * Check if rule price is stored
     *
     * @param string $id
     * @return bool
     */
    public function hasRulePrice($id)
    {
        return isset($this->rulePrices[$id]);
    }

    /**
     * Store rule price
     *
     * @param string $id
     * @param float $price
     * @return void
     */
    public function setRulePrice($id, $price)
    {
        $this->rulePrices[$id] = $price;
    }
}
