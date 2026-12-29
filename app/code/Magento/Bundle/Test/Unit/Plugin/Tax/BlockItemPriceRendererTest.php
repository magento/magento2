<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Bundle\Test\Unit\Plugin\Tax;

use Magento\Bundle\Model\Product\Price;
use Magento\Bundle\Model\Quote\Item\Option;
use Magento\Bundle\Plugin\Tax\BlockItemPriceRenderer;
use Magento\Catalog\Model\Product;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Sales\Model\Order\Item;
use Magento\Tax\Block\Item\Price\Renderer;
use PHPUnit\Framework\TestCase;

class BlockItemPriceRendererTest extends TestCase
{
    use MockCreationTrait;

    public function testDeletedBundleProductReturnsOriginalPrice(): void
    {
        $item = $this->createMock(Item::class);
        $item->method('getProductType')->willReturn('bundle');
        $item->method('getProduct')->willReturn(null);
        $renderer = $this->createMock(Renderer::class);
        $renderer->method('getItem')->willReturn($item);
        $option = $this->createMock(Option::class);
        $option->expects($this->never())->method('getSelectionOptions');

        $plugin = new BlockItemPriceRenderer($option, $this->createMock(Json::class));

        $this->assertSame(25.0, $plugin->afterGetItemDisplayPriceExclTax($renderer, 25.0));
    }

    public function testLiveDynamicBundleUsesSelectionPrices(): void
    {
        $product = $this->createPartialMockWithReflection(Product::class, ['getPriceType']);
        $product->method('getPriceType')->willReturn(Price::PRICE_TYPE_DYNAMIC);
        $item = $this->createMock(Item::class);
        $item->method('getProductType')->willReturn('bundle');
        $item->method('getProduct')->willReturn($product);
        $renderer = $this->createMock(Renderer::class);
        $renderer->method('getItem')->willReturn($item);
        $option = $this->createMock(Option::class);
        $option->method('getSelectionOptions')->with($product)->willReturn([
            [['value' => '{"price":10,"qty":2}']]
        ]);
        $serializer = new Json();
        $plugin = new BlockItemPriceRenderer($option, $serializer);

        $this->assertSame(20.0, $plugin->afterGetItemDisplayPriceExclTax($renderer, 10.0));
    }
}
