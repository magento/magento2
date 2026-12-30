<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogGraphQl\Test\Unit\Plugin\Cache;

use Magento\CatalogGraphQl\Model\Tax\CustomerTaxRates;
use Magento\CatalogGraphQl\Plugin\Cache\AddTaxRatesToProductsListKey;
use Magento\CatalogWidget\Block\Product\ProductsList;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;

class AddTaxRatesToProductsListKeyTest extends TestCase
{
    public function testAddsRatesOfEachProductTaxClass(): void
    {
        $rates = $this->createStub(CustomerTaxRates::class);
        $rates->method('isApplicable')->willReturn(true);
        $rates->method('getRateIdsByProductTaxClass')->willReturn([2 => [5, 6], 4 => []]);

        $this->assertSame(['LIST', '{"2":[5,6],"4":[]}'], $this->keyWith($rates));
    }

    public function testKeyIsUnchangedWhenRatesDoNotApply(): void
    {
        $rates = $this->createMock(CustomerTaxRates::class);
        $rates->method('isApplicable')->willReturn(false);
        $rates->expects($this->never())->method('getRateIdsByProductTaxClass');

        $this->assertSame(['LIST'], $this->keyWith($rates));
    }

    /**
     * @param CustomerTaxRates $rates
     * @return array
     */
    private function keyWith(CustomerTaxRates $rates): array
    {
        return (new AddTaxRatesToProductsListKey($rates, new Json()))
            ->afterGetCacheKeyInfo($this->createStub(ProductsList::class), ['LIST']);
    }
}
