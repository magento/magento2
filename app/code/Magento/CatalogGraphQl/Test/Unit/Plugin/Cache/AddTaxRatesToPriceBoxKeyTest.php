<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogGraphQl\Test\Unit\Plugin\Cache;

use Magento\Catalog\Model\Product;
use Magento\CatalogGraphQl\Model\Tax\CustomerTaxRates;
use Magento\CatalogGraphQl\Plugin\Cache\AddTaxRatesToPriceBoxKey;
use Magento\Framework\Pricing\Render\PriceBox;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use PHPUnit\Framework\TestCase;

class AddTaxRatesToPriceBoxKeyTest extends TestCase
{
    use MockCreationTrait;

    public function testAddsRatesOfProduct(): void
    {
        $product = $this->createPartialMockWithReflection(Product::class, ['getTaxClassId']);
        $product->method('getTaxClassId')->willReturn('2');
        $priceBox = $this->createStub(PriceBox::class);
        $priceBox->method('getSaleableItem')->willReturn($product);
        $rates = $this->createMock(CustomerTaxRates::class);
        $rates->method('isApplicable')->willReturn(true);
        $rates->expects($this->once())->method('getRateIds')->with(2)->willReturn([5, 6]);

        $this->assertSame('key-5_6', (new AddTaxRatesToPriceBoxKey($rates))->afterGetCacheKey($priceBox, 'key'));
    }

    public function testKeyIsUnchangedWhenRatesDoNotApply(): void
    {
        $rates = $this->createMock(CustomerTaxRates::class);
        $rates->method('isApplicable')->willReturn(false);
        $rates->expects($this->never())->method('getRateIds');
        $priceBox = $this->createStub(PriceBox::class);

        $this->assertSame('key', (new AddTaxRatesToPriceBoxKey($rates))->afterGetCacheKey($priceBox, 'key'));
    }
}
